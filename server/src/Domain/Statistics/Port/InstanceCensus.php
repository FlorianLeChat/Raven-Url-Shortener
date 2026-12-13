<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Port;

use App\Domain\Statistics\ValueObject\Period;

/**
 * Counts of what the instance holds, for the statistics of its administrator.
 *
 * @author Claude
 */
interface InstanceCensus
{
    /**
     * Counts the links, then those disabled, waiting for the review of a report and trusted.
     *
     * @return array{total: int, disabled: int, reported: int, trusted: int}
     */
    public function countLinksByState(): array;

    /**
     * Counts the links created by day (UTC) over the period, the days without a link left out.
     *
     * @return array<string, int> Links by day (`Y-m-d`).
     */
    public function countCreatedLinksByDay(Period $period): array;

    /**
     * Counts the reports waiting for a review.
     */
    public function countPendingReports(): int;

    /**
     * Counts the trust requests waiting for a review.
     */
    public function countPendingTrustRequests(): int;
}
