<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Link\Entity\LinkWebhook;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\Common\Collections\Criteria;
use App\Domain\Trust\Entity\TrustRequest;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\Trust\Enum\TrustRequestStatus;
use App\Domain\Statistics\ValueObject\Period;
use App\Domain\Statistics\Port\InstanceCensus;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Counts what the instance holds, for the administrator: the status of the console (see StatusCommand) and the
 *  statistics of the instance (see StatisticsService). One `COUNT` query per counter, except the active access keys,
 *  few enough to be read and filtered.
 */
final readonly class InstanceCounters implements InstanceCensus
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Counts the entities matching the criteria.
     *
     * @param class-string $entityClass
     */
    private function count(string $entityClass, Criteria $criteria): int
    {
        return $this->entityManager->getRepository($entityClass)->matching($criteria)->count();
    }

    /**
     * Counts the links created since the date.
     */
    private function countLinksSince(DateTimeImmutable $date): int
    {
        $criteria = Criteria::create(true)->where(Criteria::expr()->gte('createdAt', $date));

        return $this->count(Link::class, $criteria);
    }

    /**
     * Counts the links holding a field set to a value.
     */
    private function countLinks(string $field, bool $value): int
    {
        return $this->count(Link::class, Criteria::create(true)->where(Criteria::expr()->eq($field, $value)));
    }

    public function countLinksByState(): array
    {
        return [
            'total' => $this->count(Link::class, Criteria::create(true)),
            'disabled' => $this->countLinks('enabled', false),
            'reported' => $this->countLinks('moderation.reported', true),
            'trusted' => $this->countLinks('trust.granted', true)
        ];
    }

    /**
     * Groups the links by the UTC day of their creation date. PostgreSQL stores the date with its time zone and
     *  converts it; SQLite, the database of the tests, stores the text the PHP process wrote, in UTC.
     * @throws Exception
     */
    public function countCreatedLinksByDay(Period $period): array
    {
        $connection = $this->entityManager->getConnection();
        $isPostgreSql = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform;
        $day = $isPostgreSql ? "DATE(created_at AT TIME ZONE 'UTC')" : 'SUBSTR(created_at, 1, 10)';
        $rows = $connection->createQueryBuilder()
            ->select($day . ' AS day', 'COUNT(*) AS links')
            ->from('link')
            ->where('created_at >= :from')
            ->groupBy($day)
            ->setParameter('from', $period->from, Types::DATETIMETZ_IMMUTABLE)
            ->executeQuery()
            ->fetchAllKeyValue();
        $counts = [];

        foreach ($rows as $createdOn => $links) {
            $counts[(string) $createdOn] = is_numeric($links) ? (int) $links : 0;
        }

        return $counts;
    }

    public function countPendingReports(): int
    {
        $pendingFilter = Criteria::create(true)->where(Criteria::expr()->eq('status', ReportStatus::Pending->value));

        return $this->count(Report::class, $pendingFilter);
    }

    public function countPendingTrustRequests(): int
    {
        $pendingFilter = Criteria::create(true)
            ->where(Criteria::expr()->eq('status', TrustRequestStatus::Pending->value));

        return $this->count(TrustRequest::class, $pendingFilter);
    }

    /**
     * Counts the links, the reports, the access keys and the destinations, by label.
     *
     * @return array<string, int>
     */
    public function getCounters(): array
    {
        $links = $this->countLinksByState();
        $disabledFilter = Criteria::create(true)->where(Criteria::expr()->gte('failures', LinkWebhook::MAX_FAILURES));
        $accessKeys = $this->entityManager->getRepository(AccessKey::class)->findAll();

        return [
            'links' => $links['total'],
            'links disabled' => $links['disabled'],
            'links reported' => $links['reported'],
            'links trusted' => $links['trusted'],
            'links created in 24 hours' => $this->countLinksSince(new DateTimeImmutable('-1 day')),
            'links created in 7 days' => $this->countLinksSince(new DateTimeImmutable('-7 days')),
            'reports pending' => $this->countPendingReports(),
            'access keys active' => count(array_filter($accessKeys, static fn (AccessKey $key) => $key->isActive())),
            'destinations disabled' => $this->count(LinkWebhook::class, $disabledFilter)
                + $this->count(LinkMqttBroker::class, $disabledFilter)
        ];
    }
}
