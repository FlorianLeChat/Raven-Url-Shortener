<?php

declare(strict_types=1);

namespace App\Domain\Report\Service;

use App\Domain\Shared\Page;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Report\Entity\Report;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Report\Enum\ReportStatus;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Report\Factory\ReportFactory;
use App\Domain\Report\Port\ReportRepository;
use App\Domain\Report\Port\ReportOutcomeNotifier;
use App\Domain\Report\ValueObject\ListedReport;
use App\Domain\Report\Exception\ReportAlreadyReviewed;

/**
 * Lists the reports, and closes them with the decision of an administrator, then tells the reporter the outcome.
 * Reserved to the administrators (see AdminRouteListener).
 */
final readonly class ReviewReportService
{
    /**
     * Decisions an administrator can send: a report cannot be put back to pending.
     */
    private const array REVIEW_STATUSES = [ReportStatus::Accepted, ReportStatus::Rejected];

    public function __construct(
        private ReportRepository $reportRepository,
        private LinkRepository $linkRepository,
        private ReportOutcomeNotifier $outcomeNotifier,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Reads a status filter: an empty value lists every report.
     * @throws ValidationFailed When `status` names no status.
     *
     * @author Claude
     */
    public static function parseStatus(string $value): ?ReportStatus
    {
        if ($value === '') {
            return null;
        }

        return ReportStatus::tryFrom($value) ?? throw ValidationFailed::invalidChoice('status', $value);
    }

    /**
     * Answers a page of the reports of the status, every report when none is given, the oldest first.
     * @throws ValidationFailed When the page is below 1 or above Page::MAX_NUMBER.
     *
     * @return Page<ListedReport>
     *
     * @author Claude
     */
    public function listReports(?ReportStatus $status, int $page): Page
    {
        $repository = $this->reportRepository;
        $reports = $repository->findByStatus($status, Page::getOffset($page), Page::SIZE);

        return new Page($reports, $repository->countByStatus($status), $page);
    }

    /**
     * @throws ReportAlreadyReviewed When an administrator has already reviewed the report.
     */
    private function checkPending(Report $report): void
    {
        if ($report->status !== ReportStatus::Pending) {
            throw new ReportAlreadyReviewed();
        }
    }

    /**
     * Reads the decision.
     * @throws ValidationFailed When `status` is neither `accepted` nor `rejected`.
     */
    private function getReviewStatus(string $value): ReportStatus
    {
        $status = ReportStatus::tryFrom($value);

        if (!in_array($status, self::REVIEW_STATUSES, true)) {
            throw ValidationFailed::invalidChoice('status', $value);
        }

        return $status;
    }

    /**
     * Accepts or rejects a pending report. An accepted report disables its link; a rejected one releases it once the
     *  reports still pending no longer lock it (see LinkModeration::$reported), and `trusted` then makes it skip the
     *  warning page. Visitors can still report a trusted link, since its page may change after the review.
     * The reporter who left an email address receives the outcome from the worker, queued once the response is sent
     *  or once the console command ends (see ReportOutcomeNotifier). The link sends `link.report_reviewed`
     *  with the decision, and `link.trusted` when the review made it trusted.
     * Called by the API (see ReviewReportAction) and the console (see ReportCommand).
     * @throws ValidationFailed When `status` is neither `accepted` nor `rejected`.
     * @throws ReportAlreadyReviewed When the report has already been reviewed.
     */
    public function reviewReport(Report $report, string $status, bool $trusted): Report
    {
        $this->checkPending($report);

        $link = $report->link;
        $wasTrusted = $link->trust->granted;

        ReportFactory::review($report, $this->getReviewStatus($status), $trusted);

        $this->reportRepository->save($report);
        $this->linkRepository->updateReported($link);
        $this->outcomeNotifier->queueOutcome($report);
        $this->publisher->notify(LinkEvent::ReportReviewed, $link, [
            'report' => $report->id,
            'status' => $report->status->value
        ]);

        if (!$wasTrusted && $link->trust->granted) {
            $this->publisher->notify(LinkEvent::Trusted, $link);
        }

        return $report;
    }
}
