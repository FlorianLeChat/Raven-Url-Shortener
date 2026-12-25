<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeZone;
use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\VisitLimiter;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Link\Exception\MaxVisitsReached;
use App\Domain\Statistics\Port\VisitCountRepository;

/**
 * Counts the visits of a link, against its visit limit and in its statistics.
 *
 * @author Claude
 */
final readonly class VisitCounter
{
    public function __construct(
        private VisitLimiter $limiter,
        private LinkRepository $repository,
        private VisitCountRepository $visitCounts
    ) {
    }

    /**
     * Takes a visit from the limit of the link, the first time the client opens it (see VisitLimiter). The visit and its
     *  date are written in a single conditional update (see LinkRepository::incrementVisits()), then the new count is
     *  copied to the entity for the response.
     *
     * @return bool Whether a visit was taken: false on a link without a limit, or when the client comes back.
     * @throws MaxVisitsReached When a concurrent visit took the last one.
     *
     * @author Claude
     */
    public function takeVisit(Link $link): bool
    {
        if ($link->maxVisits === null || !$this->limiter->recordVisit($link)) {
            return false;
        }

        $visits = $this->repository->incrementVisits($link);

        if ($visits === null) {
            throw new MaxVisitsReached();
        }

        $link->visits = $visits;

        return true;
    }

    /**
     * Adds the visit to the statistics of the link, in the group of the visitor on the current UTC day (see
     *  VisitCount).
     *
     * @author Claude
     */
    public function recordStatistics(Link $link, Visitor $visitor): void
    {
        $this->visitCounts->record($link, $visitor, new DateTimeImmutable('today', new DateTimeZone('UTC')));
    }
}
