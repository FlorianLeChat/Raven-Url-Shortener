<?php

declare(strict_types=1);

namespace App\Domain\Report\Service;

use App\Domain\Shared\Caller;
use App\Domain\Shared\RateLimited;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Report\Entity\Report;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Report\Enum\ReportSource;
use App\Domain\Report\Port\ReportLimiter;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Report\Factory\ReportFactory;
use App\Domain\Report\Port\ReportRepository;
use App\Domain\Report\Port\DailyReportLimiter;
use App\Domain\Report\Exception\TooManyReports;
use App\Domain\Report\Exception\LinkAlreadyReported;
use App\Domain\Report\Exception\MaximumReportsReached;
use App\Domain\Instance\Service\InstanceSettingsService;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Files the report of a visitor, or of the daily check of the target URLs, against a link. A visitor can report a
 *  trusted link like any other: a trusted domain can still host a harmful page. A report waits for its review, and
 *  locks a link that is not trusted once enough others wait too (see ReportSettings and Link::isUnderReview()).
 *
 * @author Florian Trayon
 */
final readonly class ReportLinkService
{
    public function __construct(
        private ValidatorInterface $validator,
        private ReportRepository $repository,
        private LinkEventPublisher $publisher,
        private LinkRepository $linkRepository,
        private ReportLimiter $limiter,
        private DailyReportLimiter $dailyLimiter,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Runs the entity constraints on the report.
     * @throws ValidationFailed When at least one constraint fails, with every violation by field.
     * @throws RateLimited When the client has sent too many email addresses to check today (see DeliverableEmail).
     *
     * @author Florian Trayon
     */
    private function validateReport(Report $report): void
    {
        ValidationFailed::throwOnViolations($this->validator->validate($report));
    }

    /**
     * Only pending reports count: once an administrator has reviewed them, the link can be reported again.
     * @throws MaximumReportsReached When the link already has the maximum number of pending reports.
     *
     * @author Florian Trayon
     */
    private function checkMaximumReports(Link $link): void
    {
        $reports = $this->repository->countPending($link);
        $settings = $this->instanceSettings->getSettings()->links->reports;
        $maximum = $link->trust->granted ? $settings->trustedMax : $settings->lockingReports;

        if ($reports >= $maximum) {
            throw new MaximumReportsReached($maximum);
        }
    }

    /**
     * Validates and saves the report. The email address is optional; when given, it can report the link once. A
     *  second report from the same address is answered as the first, but neither saved nor sent: refusing it would
     *  tell anyone whether an address has reported the link.
     * A client reports a link once (see ReportLimiter) and a limited number of links a day (see DailyReportLimiter),
     *  except the administrator. A refused report counts against neither. The limits come before the search for the
     *  email address, so the second report of an address is refused as any other.
     * The language of the caller, negotiated from `Accept-Language`, is the language of the review outcome email.
     * `link.reported` reaches the operator only, with the reason but never the email address of the reporter.
     * @throws MaximumReportsReached|ValidationFailed|RateLimited
     * @throws LinkAlreadyReported When the client reported the link already.
     * @throws TooManyReports When the client has filed its reports of the day.
     *
     * @author Florian Trayon
     */
    public function createReport(Caller $caller, Link $link, string $reason, string $email): Report
    {
        $this->checkMaximumReports($link);

        $report = ReportFactory::create($link, $reason, $email !== '' ? $email : null, $caller->locale);

        $this->validateReport($report);

        if (!$caller->isAdmin) {
            $this->dailyLimiter->check();
            $this->limiter->consume($link);
            $this->dailyLimiter->consume();
        }

        if (!empty($report->email) && $this->repository->hasReported($link, $report->email)) {
            return $report;
        }

        $this->saveReport($report);

        return $report;
    }

    /**
     * Files the report of a link whose target URL is suspected by Google Safe Browsing: alone, it locks the link until
     *  an administrator reviews it, unless they turned that rule off (see ReportSettings::$lockOnThreat), and
     *  `link.reported` reaches the operator only. A trusted link loses its trust, or the
     *  report would leave it online without a warning page; the administrator gives it back with the review. The report
     *  keeps the URL, since the decision of the administrator holds for it alone.
     *
     * @author Claude
     */
    public function reportThreat(Link $link, string $reason): Report
    {
        $report = ReportFactory::create($link, $reason);
        $report->source = ReportSource::SafeBrowsing;
        $link->trust->withdraw();

        $this->saveReport($report);

        return $report;
    }

    /**
     * Saves the report, locks the link when its pending reports are enough, and sends the event.
     *
     * @author Claude
     */
    private function saveReport(Report $report): void
    {
        $this->repository->save($report);
        $this->linkRepository->updateReported($report->link);
        $this->publisher->notify(LinkEvent::Reported, $report->link, [
            'report' => $report->id,
            'reason' => $report->reason
        ]);
    }
}
