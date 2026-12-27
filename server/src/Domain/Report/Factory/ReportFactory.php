<?php

declare(strict_types=1);

namespace App\Domain\Report\Factory;

use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\Report\Enum\ReportStatus;

/**
 * Creates the reports filed by visitors and records the decision of the administrator reviewing them.
 *
 * @author Florian Trayon
 */
final class ReportFactory
{
    /**
     * Creates a pending report on the link, before its validation, with the target URL the link has at that moment.
     *
     * @author Florian Trayon
     */
    public static function create(Link $link, string $reason, ?string $email = null, string $locale = 'en'): Report
    {
        $report = new Report();
        $report->link = $link;
        $report->email = $email;
        $report->reason = $reason;
        $report->locale = $locale;
        $report->suspectedUrl = $link->url;

        return $report;
    }

    /**
     * Closes the report with the decision of the administrator and applies it to the link:
     *  an accepted report disables the link, a rejected one can mark it as trusted so it skips the warning page.
     */
    public static function review(Report $report, ReportStatus $status, bool $trusted = false): Report
    {
        $now = new DateTimeImmutable();
        $link = $report->link;

        $report->status = $status;
        $report->reviewedAt = $now;
        $report->updatedAt = $now;

        if ($status === ReportStatus::Accepted) {
            $link->setEnabled(false, true);
        }

        if ($status === ReportStatus::Rejected && $trusted) {
            $link->trust->grant(TrustSource::Administrator);
        }

        return $report;
    }
}
