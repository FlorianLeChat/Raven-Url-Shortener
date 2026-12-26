<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportSource;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Report\Port\ReportRepository;
use App\Domain\Report\ValueObject\ListedReport;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Doctrine storage of the reports.
 *
 * @extends ServiceEntityRepository<Report>
 */
final class DoctrineReportRepository extends ServiceEntityRepository implements ReportRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    public function countPending(Link $link): int
    {
        return $this->count(['link' => $link, 'status' => ReportStatus::Pending]);
    }

    public function hasReported(Link $link, string $email): bool
    {
        return $this->count(['link' => $link, 'email' => $email]) > 0;
    }

    public function hasAccepted(Link $link): bool
    {
        return $this->count(['link' => $link, 'status' => ReportStatus::Accepted]) > 0;
    }

    /**
     * Loads the link of each report in the same query, since the list describes it, with its API key, webhook and
     *  broker (see LinkKeysJoin) and its visits (see DoctrineLinkSearch::TOTAL_VISITS).
     *
     * @author Claude
     */
    public function findByStatus(?ReportStatus $status, int $offset, int $limit): array
    {
        $query = $this->createQueryBuilder('report')
            ->addSelect('link', DoctrineLinkSearch::TOTAL_VISITS)
            ->join('report.link', 'link')
            ->orderBy('report.createdAt', 'ASC')
            ->addOrderBy('report.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($status !== null) {
            $query->where('report.status = :status')->setParameter('status', $status->value);
        }

        /** @var list<array{0: Report, totalVisits: int|string}> $rows */
        $rows = LinkKeysJoin::apply($query, 'link')->getQuery()->getResult();

        return array_map(static fn (array $row) => new ListedReport($row[0], (int) $row['totalVisits']), $rows);
    }

    /**
     * @author Claude
     */
    public function countByStatus(?ReportStatus $status): int
    {
        return $this->count($status !== null ? ['status' => $status] : []);
    }

    /**
     * Lists the slugs of the links suspected by Google Safe Browsing whose report waits for an administrator, the
     *  oldest report first, for the daily summary (see UserReportSummary).
     *
     * @return list<string>
     *
     * @author Claude
     */
    public function findSuspectedSlugs(int $limit): array
    {
        /** @var list<string> */
        return $this->createQueryBuilder('report')
            ->select('link.slug')
            ->join('report.link', 'link')
            ->where('report.status = :status')
            ->andWhere('report.source = :source')
            ->setParameter('status', ReportStatus::Pending->value)
            ->setParameter('source', ReportSource::SafeBrowsing->value)
            ->orderBy('report.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function save(Report $report): void
    {
        $this->getEntityManager()->persist($report);
        $this->getEntityManager()->flush();
    }
}
