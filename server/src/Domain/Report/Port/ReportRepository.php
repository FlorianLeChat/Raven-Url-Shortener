<?php

declare(strict_types=1);

namespace App\Domain\Report\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportStatus;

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
     * Lists the reports of the status with their link, every report when none is given, the oldest first.
     *
     * @return Report[]
     *
     * @author Claude
     */
    public function findByStatus(?ReportStatus $status): array;

    /**
     * Writes the new or changed report at once.
     *
     * @author Florian Trayon
     */
    public function save(Report $report): void;
}
