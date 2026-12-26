<?php

declare(strict_types=1);

namespace App\Domain\Report\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportStatus;
use App\Domain\Report\ValueObject\ListedReport;

/**
 * Storage of the reports.
 *
 * @author Florian Trayon
 */
interface ReportRepository
{
    /**
     * Counts the reports of the link still waiting for an administrator.
     */
    public function countPending(Link $link): int;

    /**
     * Tells whether the email address has already reported the link.
     */
    public function hasReported(Link $link, string $email): bool;

    /**
     * Tells whether an administrator accepted a report of the link, which disabled it.
     */
    public function hasAccepted(Link $link): bool;

    /**
     * Lists the reports of the status with their link and its visits, every report when none is given, the oldest first, from the
     *  offset.
     *
     * @return ListedReport[]
     *
     * @author Claude
     */
    public function findByStatus(?ReportStatus $status, int $offset, int $limit): array;

    /**
     * Counts the reports of the status, every report when none is given.
     *
     * @author Claude
     */
    public function countByStatus(?ReportStatus $status): int;

    /**
     * Writes the new or changed report at once.
     *
     * @author Florian Trayon
     */
    public function save(Report $report): void;
}
