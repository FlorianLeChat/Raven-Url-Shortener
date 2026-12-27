<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use Doctrine\DBAL\Query\QueryBuilder;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Domain\Statistics\Entity\VisitCount;
use App\Domain\Statistics\ValueObject\Period;
use App\Domain\Statistics\Enum\VisitDimension;
use App\Domain\Statistics\ValueObject\TopLink;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Statistics\Port\VisitCountRepository;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Doctrine storage of the visits counted by group. Written in SQL: DQL has no upsert, and the sums by group are
 *  plain scalars that need no entity.
 *
 * @extends ServiceEntityRepository<VisitCount>
 *
 * @author Claude
 */
final class DoctrineVisitCountRepository extends ServiceEntityRepository implements VisitCountRepository
{
    public function __construct(ManagerRegistry $registry, private readonly InstanceSettingsRepository $settings)
    {
        parent::__construct($registry, VisitCount::class);
    }

    /**
     * Starts a query over the visit counts of the period, those of the link only when one is given.
     */
    private function createPeriodQuery(Period $period, ?Link $link): QueryBuilder
    {
        $query = $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->from('visit_count', 'visit')
            ->where('visit.day >= :from')
            ->setParameter('from', $period->from, Types::DATE_IMMUTABLE);

        if ($link !== null) {
            $query->andWhere('visit.link_id = :link')->setParameter('link', $link->id, UuidType::NAME);
        }

        return $query;
    }

    /**
     * Reads the sums of a query selecting a `label` and its `visits`, as integers by label.
     *
     * @return array<string, int>
     * @throws Exception
     */
    private static function fetchSums(QueryBuilder $query): array
    {
        $sums = [];

        foreach ($query->executeQuery()->fetchAllKeyValue() as $label => $visits) {
            $sums[(string) $label] = is_numeric($visits) ? (int) $visits : 0;
        }

        return $sums;
    }

    /**
     * Adds a visit to the group of the visitor when the link already counts it on the day.
     *
     * @return bool Whether the group exists.
     * @throws Exception
     *
     * @author Claude
     */
    private function incrementGroup(Link $link, Visitor $visitor, DateTimeImmutable $day): bool
    {
        return $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE visit_count SET visits = visits + 1
            WHERE link_id = :link AND day = :day AND browser = :browser AND operating_system = :system
                AND device = :device AND referrer_host = :referrer',
            [
                'link' => $link->id,
                'day' => $day,
                'browser' => $visitor->browser->value,
                'system' => $visitor->operatingSystem->value,
                'device' => $visitor->device->value,
                'referrer' => $visitor->referrerHost
            ],
            ['link' => UuidType::NAME, 'day' => Types::DATE_IMMUTABLE]
        ) > 0;
    }

    /**
     * Tells whether the link counts as many groups as it may on the day.
     *
     * @throws Exception
     *
     * @author Claude
     */
    private function isDayFull(Link $link, DateTimeImmutable $day): bool
    {
        $groups = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM visit_count WHERE link_id = :link AND day = :day',
            ['link' => $link->id, 'day' => $day],
            ['link' => UuidType::NAME, 'day' => Types::DATE_IMMUTABLE]
        );

        return is_numeric($groups) && (int) $groups >= VisitCount::MAX_DAILY_GROUPS;
    }

    /**
     * Adds one to a group already counted, which most visits belong to. For a new group, the groups and the hosts of
     *  the day are counted first, then the group is inserted, or incremented when another visit inserted it meanwhile
     *  (PostgreSQL, SQLite 3.24+). Two new groups counted at the same instant may each pass a limit, which bounds the
     *  rows and needs no exact count.
     * @throws Exception
     */
    public function record(Link $link, Visitor $visitor, DateTimeImmutable $day): void
    {
        if ($this->incrementGroup($link, $visitor, $day)) {
            return;
        }

        $visitor = $this->isDayFull($link, $day) ? $visitor->withoutDetails() : $visitor;
        $sql = 'INSERT INTO visit_count (link_id, day, browser, operating_system, device, referrer_host, visits)
            VALUES (:link, :day, :browser, :system, :device, CASE
                WHEN CAST(:referrer AS VARCHAR(253)) = \'\' THEN \'\'
                WHEN EXISTS (
                    SELECT 1 FROM visit_count
                    WHERE link_id = :link AND day = :day AND referrer_host = :referrer
                ) THEN CAST(:referrer AS VARCHAR(253))
                WHEN (
                    SELECT COUNT(DISTINCT referrer_host) FROM visit_count
                    WHERE link_id = :link AND day = :day AND referrer_host NOT IN (\'\', :other)
                ) < :limit THEN CAST(:referrer AS VARCHAR(253))
                ELSE CAST(:other AS VARCHAR(253))
            END, 1)
            ON CONFLICT (link_id, day, browser, operating_system, device, referrer_host)
            DO UPDATE SET visits = visit_count.visits + 1';

        $this->getEntityManager()->getConnection()->executeStatement(
            $sql,
            [
                'link' => $link->id,
                'day' => $day,
                'browser' => $visitor->browser->value,
                'system' => $visitor->operatingSystem->value,
                'device' => $visitor->device->value,
                'referrer' => $visitor->referrerHost,
                'other' => VisitCount::OTHER_REFERRERS,
                'limit' => $this->settings->get()->links->statistics->referrerHosts
            ],
            ['link' => UuidType::NAME, 'day' => Types::DATE_IMMUTABLE, 'limit' => Types::INTEGER]
        );
    }

    /**
     * @throws Exception
     */
    public function countByDay(Period $period, ?Link $link = null): array
    {
        $query = $this->createPeriodQuery($period, $link)
            ->select('visit.day AS label', 'SUM(visit.visits) AS visits')
            ->groupBy('visit.day');

        return self::fetchSums($query);
    }

    /**
     * Equal counts are ordered by their value, so the order of a breakdown never changes between two readings.
     * @throws Exception
     */
    public function countBy(VisitDimension $dimension, Period $period, ?Link $link = null): array
    {
        $column = 'visit.' . $this->getClassMetadata()->getColumnName($dimension->value);
        $query = $this->createPeriodQuery($period, $link)
            ->select($column . ' AS label', 'SUM(visit.visits) AS visits')
            ->groupBy($column)
            ->orderBy('visits', 'DESC')
            ->addOrderBy($column, 'ASC');

        return self::fetchSums($query);
    }

    /**
     * @throws Exception
     *
     * @author Claude
     */
    public function countOrigins(Period $period, ?Link $link = null): array
    {
        $query = $this->createPeriodQuery($period, $link)
            ->select("CASE WHEN visit.referrer_host = '' THEN 'direct' ELSE 'external' END AS label")
            ->addSelect('SUM(visit.visits) AS visits')
            ->groupBy('label');

        return array_merge(['direct' => 0, 'external' => 0], self::fetchSums($query));
    }

    /**
     * Equal counts are ordered by host, so the list never changes between two readings.
     * @throws Exception
     *
     * @author Claude
     */
    public function findTopReferrers(Period $period, int $limit, ?Link $link = null): array
    {
        $query = $this->createPeriodQuery($period, $link)
            ->select('visit.referrer_host AS label', 'SUM(visit.visits) AS visits')
            ->andWhere("visit.referrer_host <> ''")
            ->groupBy('visit.referrer_host')
            ->orderBy('visits', 'DESC')
            ->addOrderBy('visit.referrer_host', 'ASC')
            ->setMaxResults($limit);

        return self::fetchSums($query);
    }

    /**
     * Equal counts are ordered by slug, so the list never changes between two readings.
     * @throws Exception
     */
    public function findTopLinks(Period $period, int $limit, ?LinkApiKey $apiKey = null): array
    {
        $connection = $this->getEntityManager()->getConnection();
        $query = $this->createPeriodQuery($period, null)
            ->select('link.id', 'link.slug', 'SUM(visit.visits) AS visits')
            ->innerJoin('visit', 'link', 'link', 'link.id = visit.link_id')
            ->groupBy('link.id', 'link.slug')
            ->orderBy('visits', 'DESC')
            ->addOrderBy('link.slug', 'ASC')
            ->setMaxResults($limit);

        if ($apiKey !== null) {
            $query->andWhere('link.api_key_id = :apiKey')->setParameter('apiKey', $apiKey->id, UuidType::NAME);
        }

        $rows = $query->executeQuery()->fetchAllAssociative();
        $uuidType = Type::getType(UuidType::NAME);
        $platform = $connection->getDatabasePlatform();

        return array_map(static function (array $row) use ($uuidType, $platform): TopLink {
            /** @var Uuid $id */
            $id = $uuidType->convertToPHPValue($row['id'], $platform);

            $slug = is_string($row['slug']) ? $row['slug'] : '';
            $visits = is_numeric($row['visits']) ? (int) $row['visits'] : 0;

            return new TopLink($id, $slug, $visits);
        }, $rows);
    }

    /**
     * Deletes the visit counts of the days before the date, for the retention of the statistics
     *  (see VisitCountCleanup).
     * @return int Number of groups deleted.
     * @throws Exception
     */
    public function deleteBefore(DateTimeImmutable $day): int
    {
        return (int) $this->getEntityManager()->getConnection()->executeStatement(
            'DELETE FROM visit_count WHERE day < :day',
            ['day' => $day],
            ['day' => Types::DATE_IMMUTABLE]
        );
    }
}
