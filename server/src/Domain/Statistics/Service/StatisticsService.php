<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Service\LinkAccessGuard;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Statistics\ValueObject\Period;
use App\Domain\Statistics\Port\InstanceCensus;
use App\Domain\Statistics\Enum\VisitDimension;
use App\Domain\Statistics\ValueObject\VisitSummary;
use App\Domain\Statistics\Port\VisitCountRepository;
use App\Domain\Statistics\ValueObject\InstanceSummary;

/**
 * Reads the statistics of a link for its creator or the administrator, and those of the whole instance
 *  for the administrator.
 *
 * @author Claude
 */
final readonly class StatisticsService
{
    /**
     * Referrer hosts a summary lists, the most visits first.
     */
    public const int REFERRER_HOSTS = 10;

    /**
     * Links the statistics of the instance list, the most visited first.
     */
    public const int TOP_LINKS = 10;

    public function __construct(
        private VisitCountRepository $visits,
        private InstanceCensus $census,
        private LinkAccessGuard $accessGuard
    ) {
    }

    /**
     * Gives every day of the period its count, the oldest first, zero for a day the counts leave out.
     *
     * @param array<string, int> $counts Counts by day (`Y-m-d`).
     * @return array<string, int>
     */
    private static function fillDays(Period $period, array $counts): array
    {
        $days = array_fill_keys($period->listDays(), 0);

        return array_merge($days, array_intersect_key($counts, $days));
    }

    /**
     * Summarizes the visits of the link, or of every link when none is given. The direct visits are those
     *  without a referrer host, and only the first REFERRER_HOSTS hosts are listed.
     */
    private function summarize(Period $period, ?Link $link = null): VisitSummary
    {
        $daily = self::fillDays($period, $this->visits->countByDay($period, $link));
        $referrers = $this->visits->countBy(VisitDimension::ReferrerHost, $period, $link);
        $directVisits = $referrers[''] ?? 0;

        unset($referrers['']);

        return new VisitSummary(
            $period,
            array_sum($daily),
            $daily,
            $this->visits->countBy(VisitDimension::Browser, $period, $link),
            $this->visits->countBy(VisitDimension::OperatingSystem, $period, $link),
            $this->visits->countBy(VisitDimension::Device, $period, $link),
            $directVisits,
            array_sum($referrers),
            array_slice($referrers, 0, self::REFERRER_HOSTS, true)
        );
    }

    /**
     * Answers the visits of the link over the last days once the API key of its creator is checked, a disabled link
     *  included, as the management page reads it (see ManageLinkService::getLink()). An administrator reads any link.
     * @throws ValidationFailed When the number of days is not a length of Period.
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired
     * @throws LinkReported When a report of the link still waits for an administrator.
     */
    public function getLinkStatistics(Caller $caller, Link $link, int $days): VisitSummary
    {
        $this->accessGuard->checkOwnership($caller, $link);

        return $this->summarize(new Period($days), $link);
    }

    /**
     * Answers the state of the instance and its visits over the last days, for its administrator.
     * @throws ValidationFailed When the number of days is not a length of Period.
     */
    public function getInstanceStatistics(int $days): InstanceSummary
    {
        $period = new Period($days);

        return new InstanceSummary(
            $this->census->countLinksByState(),
            self::fillDays($period, $this->census->countCreatedLinksByDay($period)),
            $this->census->countPendingReports(),
            $this->census->countPendingTrustRequests(),
            $this->summarize($period),
            $this->visits->findTopLinks($period, self::TOP_LINKS)
        );
    }
}
