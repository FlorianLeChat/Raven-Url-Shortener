<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Symfony\Component\Uid\Uuid;

/**
 * Email of the outcome of a reviewed report to its reporter (see ReportReviewMailer::sendOutcome()).
 *  The message names the report only: the queue never holds the email address, read again when it is sent.
 */
final readonly class SendReportOutcome
{
    public function __construct(public Uuid $reportId)
    {
    }
}
