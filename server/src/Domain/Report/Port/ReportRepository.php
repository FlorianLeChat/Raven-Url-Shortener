<?php

declare(strict_types=1);

namespace App\Domain\Report\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;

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
     * Writes the new or changed report at once.
     *
     * @author Florian Trayon
     */
    public function save(Report $report): void;
}
