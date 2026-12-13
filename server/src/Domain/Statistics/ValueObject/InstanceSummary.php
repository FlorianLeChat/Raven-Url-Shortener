<?php

declare(strict_types=1);

namespace App\Domain\Statistics\ValueObject;

/**
 * State of the instance for its administrator: what the links are now, the links created and the visits over
 *  a period, the most visited links and what waits for a review.
 *
 * @author Claude
 */
final readonly class InstanceSummary
{
    /**
     * @param array{total: int, disabled: int, reported: int, trusted: int} $links Links of the instance, by state.
     * @param array<string, int> $createdLinks Links created by day (`Y-m-d`), every day of the period included.
     * @param list<TopLink> $topLinks Most visited links over the period, the most visited first.
     */
    public function __construct(
        public array $links,
        public array $createdLinks,
        public int $pendingReports,
        public int $pendingTrustRequests,
        public VisitSummary $visits,
        public array $topLinks
    ) {
    }
}
