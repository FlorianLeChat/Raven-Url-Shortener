<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Statistics\ValueObject\Period;
use App\Domain\Statistics\ValueObject\TopLink;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Statistics\ValueObject\LinkRanking;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Statistics\ValueObject\VisitSummary;
use App\Domain\Statistics\ValueObject\InstanceSummary;

/**
 * Builds the responses of the statistics endpoints. Each count becomes an object naming what it counts, so a list
 *  keeps its order once decoded, as a JSON object would not promise.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 *
 * @author Claude
 */
final readonly class StatisticsResponder
{
    /**
     * Turns counts by key into a list of objects holding the key under `$name` and the count under `$countName`.
     *
     * @param array<string, int> $counts
     * @return list<array<string, int|string>>
     */
    private static function listCounts(array $counts, string $name, string $countName = 'visits'): array
    {
        $list = [];

        foreach ($counts as $key => $count) {
            $list[] = [$name => (string) $key, $countName => $count];
        }

        return $list;
    }

    /**
     * Describes the period: its length and its first and last days.
     *
     * @return array{days: int, from: string, to: string}
     */
    private static function normalizePeriod(Period $period): array
    {
        return [
            'days' => $period->days,
            'from' => $period->from->format(Period::DAY_FORMAT),
            'to' => $period->to->format(Period::DAY_FORMAT)
        ];
    }

    /**
     * Describes the visits of a summary, without its period.
     *
     * @return array<string, mixed>
     */
    private static function normalizeVisits(VisitSummary $summary): array
    {
        return [
            'total' => $summary->total,
            'daily' => self::listCounts($summary->daily, 'date'),
            'browsers' => self::listCounts($summary->browsers, 'name'),
            'operatingSystems' => self::listCounts($summary->operatingSystems, 'name'),
            'devices' => self::listCounts($summary->devices, 'name'),
            'referrers' => [
                'direct' => $summary->directVisits,
                'external' => $summary->externalVisits,
                'hosts' => self::listCounts($summary->referrerHosts, 'host')
            ]
        ];
    }

    /**
     * Answers the visits of a link.
     */
    public function link(VisitSummary $summary): JsonResponse
    {
        $body = ['period' => self::normalizePeriod($summary->period)] + self::normalizeVisits($summary);

        return new JsonResponse($body, Response::HTTP_OK);
    }

    /**
     * Describes a link of a ranking, with its visits.
     *
     * @return array{id: string, slug: string, visits: int}
     *
     * @author Claude
     */
    private static function normalizeTopLink(TopLink $link): array
    {
        return ['id' => $link->id->toRfc4122(), 'slug' => $link->slug, 'visits' => $link->visits];
    }

    /**
     * Answers the most visited links of a management key.
     *
     * @author Claude
     */
    public function ranking(LinkRanking $ranking): JsonResponse
    {
        return new JsonResponse([
            'period' => self::normalizePeriod($ranking->period),
            'items' => array_map(self::normalizeTopLink(...), $ranking->links)
        ], Response::HTTP_OK);
    }

    /**
     * Answers the statistics of the instance.
     */
    public function instance(InstanceSummary $summary): JsonResponse
    {
        return new JsonResponse([
            'period' => self::normalizePeriod($summary->visits->period),
            'links' => $summary->links + [
                'created' => array_sum($summary->createdLinks),
                'createdDaily' => self::listCounts($summary->createdLinks, 'date', 'links')
            ],
            'pending' => [
                'reports' => $summary->pendingReports,
                'trustRequests' => $summary->pendingTrustRequests
            ],
            'visits' => self::normalizeVisits($summary->visits),
            'topLinks' => array_map(self::normalizeTopLink(...), $summary->topLinks)
        ], Response::HTTP_OK);
    }
}
