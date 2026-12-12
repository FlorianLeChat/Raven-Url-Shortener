<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Report\Port\ReportRepository;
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
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function save(Report $report): void
    {
        $this->getEntityManager()->persist($report);
        $this->getEntityManager()->flush();
    }
}
