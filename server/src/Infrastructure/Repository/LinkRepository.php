<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use DateTimeImmutable;
use App\Domain\Entity\Link;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Enum\ReportStatus;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Routing\Requirement\Requirement;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Repository of the links.
 *
 * @extends ServiceEntityRepository<Link>
 */
final class LinkRepository extends ServiceEntityRepository
{
    /**
     * Expression of `#[MapEntity]` giving an action the link named by the `{identifier}` of its route, its UUID
     *  or its slug, through findOneByIdentifier().
     */
    public const string FIND_BY_IDENTIFIER = 'repository.findOneByIdentifier(identifier)';

    /**
     * A UUID v7, the format of the link identifiers.
     */
    private const string UUID_PATTERN = '{^' . Requirement::UUID_V7 . '$}D';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Link::class);
    }

    /**
     * Finds a link by its identifier, or by its slug when the value is not a UUID v7, with its API key,
     *  its webhook and its MQTT broker in the same query: the API key is the inverse side of its relation,
     *  which Doctrine would load with a query of its own, and every visit reads the destinations.
     */
    public function findOneByIdentifier(string $identifier): ?Link
    {
        $isId = preg_match(self::UUID_PATTERN, $identifier) === 1;
        $query = $this->createQueryBuilder('link')
            ->addSelect('apiKey', 'webhook', 'broker')
            ->leftJoin('link.apiKey', 'apiKey')
            ->leftJoin('apiKey.webhook', 'webhook')
            ->leftJoin('apiKey.mqttBroker', 'broker');

        if ($isId) {
            $query->where('link.id = :id')->setParameter('id', Uuid::fromString($identifier), UuidType::NAME);
        } else {
            $query->where('link.slug = :slug')->setParameter('slug', $identifier);
        }

        /** @var Link|null */
        return $query->getQuery()->getOneOrNullResult();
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
     * Computes again whether a report of the link still waits for an administrator, after a review, in a single
     *  update: a report filed meanwhile cannot be missed. Written in SQL for `EXISTS` and `RETURNING`.
     *
     * @throws Exception
     */
    public function updateReported(Link $link): void
    {
        $sql = 'UPDATE link SET reported = EXISTS (
                SELECT 1 FROM report WHERE report.link_id = link.id AND report.status = :pending
            )
            WHERE id = :id
            RETURNING reported';

        $reported = $this->getEntityManager()->getConnection()->executeQuery(
            $sql,
            ['pending' => ReportStatus::Pending->value, 'id' => $link->id],
            ['id' => UuidType::NAME]
        )->fetchOne();

        $link->reported = (bool) $reported;
    }

    /**
     * Writes a new password hash of the link in a single DQL update, leaving the entity as it is: a flush
     *  after a counted visit would write back the visit count the entity holds (see incrementVisits()).
     */
    public function updatePassword(Link $link, string $hashedPassword): void
    {
        $this->createQueryBuilder('link')
            ->update()
            ->set('link.password', ':password')
            ->where('link.id = :id')
            ->setParameter('password', $hashedPassword)
            ->setParameter('id', $link->id, UuidType::NAME)
            ->getQuery()
            ->execute();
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
