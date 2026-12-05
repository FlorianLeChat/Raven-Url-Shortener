<?php

declare(strict_types=1);

namespace App\Domain\Report\Port;

use App\Domain\Report\Entity\Report;

/**
 * Tells the reporter who left an email address the outcome of the review of the report.
 */
interface ReportOutcomeNotifier
{
    /**
     * Queues the outcome of the reviewed report, sent once the request or the console command ends.
     */
    public function queueOutcome(Report $report): void;
}
