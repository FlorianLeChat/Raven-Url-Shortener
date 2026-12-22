<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkState;
use Doctrine\ORM\NoResultException;
use App\Domain\Link\Port\LinkSearch;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Doctrine search of the links, with `LIKE` on the slug and the target URL.
 *
 * @author Claude
 */
final readonly class DoctrineLinkSearch implements LinkSearch
{
    /**
     * Characters of a `LIKE` pattern escaped with `!`, the escape character of the searches.
     */
    private const array LIKE_ESCAPES = ['!' => '!!', '%' => '!%', '_' => '!_'];

    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * Keeps the links in the state. An expired link is one a visitor is refused for its date or its visits, as
     *  GetLinkDetailsService and Link::hasReachedMaxVisits() decide.
     *
     * @author Claude
     */
    private static function filterByState(QueryBuilder $builder, LinkState $state): void
    {
        $builder->andWhere(match ($state) {
            LinkState::Reported => 'link.reported = true',
            LinkState::Disabled => 'link.enabled = false',
            LinkState::Expired => 'link.expiresAt <= :now OR link.visits >= link.maxVisits',
            LinkState::Trusted => 'link.trusted = true',
            LinkState::PasswordProtected => 'link.password IS NOT NULL'
        });

        if ($state === LinkState::Expired) {
            $builder->setParameter('now', new DateTimeImmutable(), Types::DATETIMETZ_IMMUTABLE);
        }
    }

    /**
     * Narrows a query of the links to those holding the text. The wildcards of `LIKE` the text holds are escaped,
     *  so `_` and `%` match themselves.
     *
     * @author Claude
     */
    private static function filterByText(QueryBuilder $builder, string $query): void
    {
        $pattern = '%' . strtr(mb_strtolower($query), self::LIKE_ESCAPES) . '%';
        $builder
            ->where("LOWER(link.slug) LIKE :pattern ESCAPE '!'")
            ->orWhere("LOWER(link.url) LIKE :pattern ESCAPE '!'")
            ->setParameter('pattern', $pattern);

        if (Uuid::isValid($query)) {
            $builder->orWhere('link.id = :id')->setParameter('id', Uuid::fromString($query), UuidType::NAME);
        }
    }

    /**
     * Builds the query of the links search() matches. The text comes first: its alternatives are then grouped before
     *  the state narrows them.
     *
     * @author Claude
     */
    private function createSearchQuery(string $query, ?LinkState $state): QueryBuilder
    {
        $builder = $this->entityManager->createQueryBuilder()->from(Link::class, 'link');

        if ($query !== '') {
            self::filterByText($builder, $query);
        }

        if ($state !== null) {
            self::filterByState($builder, $state);
        }

        return $builder;
    }

    /**
     * Loads the API key, the webhook and the MQTT broker of each link in the same query, as the link repository.
     *
     * @author Claude
     */
    public function search(string $query, ?LinkState $state, int $offset, int $limit): array
    {
        /** @var Link[] */
        return $this->createSearchQuery($query, $state)
            ->select('link', 'apiKey', 'webhook', 'broker')
            ->leftJoin('link.apiKey', 'apiKey')
            ->leftJoin('apiKey.webhook', 'webhook')
            ->leftJoin('apiKey.mqttBroker', 'broker')
            ->orderBy('link.createdAt', 'DESC')
            ->addOrderBy('link.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @throws NoResultException|NonUniqueResultException
     *
     * @author Claude
     */
    public function countMatches(string $query, ?LinkState $state): int
    {
        return (int) $this->createSearchQuery($query, $state)
            ->select('COUNT(link.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
