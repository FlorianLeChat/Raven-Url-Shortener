<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkSort;
use App\Domain\Link\Enum\LinkState;
use Doctrine\ORM\NoResultException;
use App\Domain\Link\Port\LinkSearch;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\ValueObject\FoundLink;
use Doctrine\ORM\NonUniqueResultException;
use App\Domain\Statistics\Entity\VisitCount;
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

    /**
     * Visits the statistics keep of a link, 0 without any. Its group index starts with the link, so the sum reads the
     *  rows of that link alone. The query must select its links under the alias `link`.
     *
     * @author Claude
     */
    public const string TOTAL_VISITS = '(SELECT COALESCE(SUM(visit.visits), 0) FROM ' . VisitCount::class
        . ' visit WHERE visit.link = link) AS totalVisits';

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
            LinkState::Reported => 'link.moderation.reported = true',
            LinkState::Disabled => 'link.enabled = false',
            LinkState::Expired => 'link.expiresAt <= :now OR link.visits >= link.maxVisits',
            LinkState::Trusted => 'link.trust.granted = true',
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
     * Orders the links. The identifier settles the links created at the same instant, so a link never shows on two
     *  pages.
     *
     * @author Claude
     */
    private static function sort(QueryBuilder $builder, LinkSort $sort): void
    {
        $direction = $sort === LinkSort::Oldest ? 'ASC' : 'DESC';

        if ($sort === LinkSort::Visits) {
            $builder->orderBy('totalVisits', 'DESC');
        }

        $builder->addOrderBy('link.createdAt', $direction)->addOrderBy('link.id', $direction);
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
     * Loads the API key, the webhook and the MQTT broker of each link in the same query, as the link repository, and
     *  sums its visits. The order by visits sums those of every link that matches; any other one, only those of the page.
     *
     * @author Claude
     */
    public function search(string $query, ?LinkState $state, LinkSort $sort, int $offset, int $limit): array
    {
        $builder = $this->createSearchQuery($query, $state)
            ->select('link', 'apiKey', 'webhook', 'broker', self::TOTAL_VISITS)
            ->leftJoin('link.apiKey', 'apiKey')
            ->leftJoin('apiKey.webhook', 'webhook')
            ->leftJoin('apiKey.mqttBroker', 'broker')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        self::sort($builder, $sort);

        /** @var list<array{0: Link, totalVisits: int|string}> $rows */
        $rows = $builder->getQuery()->getResult();

        return array_map(static fn (array $row) => new FoundLink($row[0], (int) $row['totalVisits']), $rows);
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
