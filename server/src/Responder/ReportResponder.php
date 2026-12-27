<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\Page;
use App\Domain\Report\Entity\Report;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Report\ValueObject\ListedReport;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the responses of the report endpoints: the report with the reported link (see LinkNormalizer).
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class ReportResponder
{
    /**
     * Describes the report with the reported link, for the administrator.
     *
     * @return array<string, mixed>
     */
    private static function normalize(Report $report): array
    {
        return [
            'id' => $report->id,
            'link' => LinkNormalizer::normalize($report->link),
            'source' => $report->source->value,
            'suspectedUrl' => $report->suspectedUrl,
            'reason' => $report->reason,
            'email' => $report->email,
            'status' => $report->status->value,
            'reviewedAt' => $report->reviewedAt,
            'createdAt' => $report->createdAt,
            'updatedAt' => $report->updatedAt
        ];
    }

    /**
     * Answers the new report with a 201 status, without its link: anyone can report a link, also one whose password,
     *  visit limit or state keeps its target URL from them.
     */
    public function created(Report $report): JsonResponse
    {
        return new JsonResponse([
            'id' => $report->id,
            'reason' => $report->reason,
            'status' => $report->status->value,
            'createdAt' => $report->createdAt
        ], Response::HTTP_CREATED);
    }

    /**
     * Answers the reviewed report.
     */
    public function reviewed(Report $report): JsonResponse
    {
        return new JsonResponse(self::normalize($report), Response::HTTP_OK);
    }

    /**
     * Answers a page of the reports listed, each with the visits of its link, and their number on every page.
     *
     * @param Page<ListedReport> $page
     *
     * @author Claude
     */
    public function page(Page $page): JsonResponse
    {
        $body = PageNormalizer::normalize(
            $page,
            static fn (ListedReport $listed): array => [
                ...self::normalize($listed->report),
                'totalVisits' => $listed->totalVisits
            ]
        );

        return new JsonResponse($body, Response::HTTP_OK);
    }
}
