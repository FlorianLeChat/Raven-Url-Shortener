<?php

declare(strict_types=1);

namespace App\Domain\Statistics\ValueObject;

/**
 * Visits of a link, or of every link, over a period: their total, their count on each day and their breakdowns,
 *  each sorted from the most visits to the fewest.
 *
 * @author Claude
 */
final readonly class VisitSummary
{
    /**
     * @param array<string, int> $daily Visits by day (`Y-m-d`), every day of the period included, the oldest first.
     * @param array<string, int> $browsers Visits by Browser value.
     * @param array<string, int> $operatingSystems Visits by OperatingSystem value.
     * @param array<string, int> $devices Visits by Device value.
     * @param array<string, int> $referrerHosts Visits by referrer host, the first ones only (see StatisticsService).
     */
    public function __construct(
        public Period $period,
        public int $total,
        public array $daily,
        public array $browsers,
        public array $operatingSystems,
        public array $devices,
        public int $directVisits,
        public int $externalVisits,
        public array $referrerHosts
    ) {
    }
}
