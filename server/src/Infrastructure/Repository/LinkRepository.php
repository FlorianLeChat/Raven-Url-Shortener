<?php

namespace App\Infrastructure\Repository;

use DateTimeImmutable;
use App\Domain\Entity\Link;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Repository of the links.
 *
 * @extends ServiceEntityRepository<Link>
 */
final class LinkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Link::class);
    }

    /**
     * Persists the link, and writes it at once when `$flush` is set.
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function save(Link $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Counts a visit of a link holding a visit limit and stamps its visit date, unless it has run out of visits.
     * A single conditional update, so two concurrent visits cannot both take the last one. It is written in SQL:
     *  DQL has no `RETURNING`, which gives the new count without a second query (PostgreSQL, SQLite 3.35+).
     *
     * @return int|null The visits counted, this one included, or null when the link has run out of visits.
     * @throws Exception
     */
    public function incrementVisits(Link $link): ?int
    {
        $sql = 'UPDATE link SET visits = visits + 1, visited_at = :now
            WHERE id = :id AND visits < max_visits
            RETURNING visits';

        $visits = $this->getEntityManager()->getConnection()->executeQuery(
            $sql,
            ['now' => new DateTimeImmutable(), 'id' => $link->id],
            ['now' => Types::DATETIMETZ_IMMUTABLE, 'id' => UuidType::NAME]
        )->fetchOne();

        return is_numeric($visits) ? (int) $visits : null;
    }

    /**
     * Deletes the link with its reports and its API key, at once when `$flush` is set.
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function remove(Link $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
