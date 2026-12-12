<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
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
     * Narrows a query of the links to those search() matches. The wildcards of `LIKE` the query holds are escaped,
     *  so `_` and `%` match themselves.
     *
     * @author Claude
     */
    private function createSearchQuery(string $query): QueryBuilder
    {
        $builder = $this->entityManager->createQueryBuilder()->from(Link::class, 'link');

        if ($query === '') {
            return $builder;
        }

        $pattern = '%' . strtr(mb_strtolower($query), self::LIKE_ESCAPES) . '%';
        $builder
            ->where("LOWER(link.slug) LIKE :pattern ESCAPE '!'")
            ->orWhere("LOWER(link.url) LIKE :pattern ESCAPE '!'")
            ->setParameter('pattern', $pattern);

        if (Uuid::isValid($query)) {
            $builder->orWhere('link.id = :id')->setParameter('id', Uuid::fromString($query), UuidType::NAME);
        }

        return $builder;
    }

    /**
     * Loads the API key, the webhook and the MQTT broker of each link in the same query, as the link repository.
     *
     * @author Claude
     */
    public function search(string $query, int $offset, int $limit): array
    {
        /** @var Link[] */
        return $this->createSearchQuery($query)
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
    public function countMatches(string $query): int
    {
        return (int) $this->createSearchQuery($query)
            ->select('COUNT(link.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
