<?php

declare(strict_types=1);

namespace App\Domain\Report\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Report\Entity\Report;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Report\Port\ReportRepository;
use App\Domain\Report\Factory\ReportFactory;
use App\Domain\Report\Exception\DuplicateReport;
use App\Domain\Report\Exception\MaximumReportsReached;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Files the report of a visitor against a link. A trusted link can be reported like any other:
 *  a trusted domain can still host a harmful page.
 *
 * @author Florian Trayon
 */
final readonly class ReportLinkService
{
    private const int MAX_REPORTS_PER_LINK = 3;

    public function __construct(
        private ValidatorInterface $validator,
        private ReportRepository $repository,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Runs the entity constraints on the report.
     * @throws ValidationFailed When at least one constraint fails, with every violation by field.
     *
     * @author Florian Trayon
     */
    private function validateReport(Report $report): void
    {
        ValidationFailed::throwOnViolations($this->validator->validate($report));
    }

    /**
     * @throws DuplicateReport When this email address has already reported the link.
     *
     * @author Florian Trayon
     */
    private function checkReportExists(Link $link, string $email): void
    {
        if ($this->repository->hasReported($link, $email)) {
            throw new DuplicateReport();
        }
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

        if ($reports >= self::MAX_REPORTS_PER_LINK) {
            throw new MaximumReportsReached(self::MAX_REPORTS_PER_LINK);
        }
    }

    /**
     * Validates and saves the report. The email address is optional; when given, it can report the link once.
     * The language of the caller, negotiated from `Accept-Language`, is the language of the review outcome email.
     * `link.reported` reaches the operator only, with the reason but never the email address of the reporter.
     *
     * @author Florian Trayon
     */
    public function createReport(Caller $caller, Link $link, string $reason, string $email): Report
    {
        $this->checkMaximumReports($link);

        $report = ReportFactory::create($link, $reason, $email !== '' ? $email : null, $caller->locale);

        $this->validateReport($report);

        if (!empty($report->email)) {
            $this->checkReportExists($link, $report->email);
        }

        $this->repository->save($report);
        $this->publisher->notify(LinkEvent::Reported, $link, ['report' => $report->id, 'reason' => $report->reason]);

        return $report;
    }
}
