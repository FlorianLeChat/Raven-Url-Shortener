<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use DateTimeImmutable;
use IntlDateFormatter;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use App\Domain\Report\Entity\Report;
use Symfony\Component\Mailer\MailerInterface;
use App\Domain\Report\Port\ReportOutcomeNotifier;
use App\Infrastructure\Messaging\SendReportOutcome;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use App\Infrastructure\Persistence\Repository\DoctrineReportRepository;

/**
 * Emails the reporter the outcome of the review of their report, in the language of the report request.
 * The email is the `report_outcome` template pair (see EmailRenderer), whose texts are the `report.<status>.*` keys
 *  of the `emails` translation domain.
 * The email names the link by its slug only: the target URL of an accepted report must not become a clickable link.
 * Outcomes are queued during the request and handed to Messenger on `kernel.terminate` (see `config/services.php`),
 *  once FrankenPHP has sent the response; a review from the console (see ReportCommand) hands them
 *  on `console.terminate`. The `worker` service sends them, and tries a failed email again (see sendOutcome()):
 *  a slow SMTP server holds neither the administrator nor the FrankenPHP worker.
 */
final class ReportReviewMailer implements ReportOutcomeNotifier
{
    /**
     * @var Report[] Reports whose outcome waits for the end of the request.
     */
    private array $queuedReports = [];

    /**
     * @param bool $isSmtpEnabled Whether emails can be sent (`SMTP_ENABLED`).
     */
    public function __construct(
        private readonly bool $isSmtpEnabled,
        private readonly LoggerInterface $logger,
        private readonly MailerInterface $mailer,
        private readonly EmailRenderer $renderer,
        private readonly TranslatorInterface $translator,
        private readonly MessageBusInterface $bus,
        private readonly DoctrineReportRepository $repository
    ) {
    }

    /**
     * Builds the email of the review outcome in the locale of the report, its dates written out in that locale
     *  ("28 November 2026", "28 novembre 2026"). A queued report is always reviewed: the review time falls back
     *  to now only to satisfy the nullable column.
     */
    private function createEmail(Report $report, string $address): Email
    {
        $slug = $report->link->slug;
        $locale = $report->locale;
        $status = $report->status->value;
        $dateFormatter = new IntlDateFormatter($locale, IntlDateFormatter::LONG, IntlDateFormatter::NONE);

        $subject = $this->translator->trans(
            sprintf('report.%s.subject', $status),
            ['%slug%' => $slug],
            'emails',
            $locale
        );

        return $this->renderer->create(new Address($address), $subject, 'report_outcome', [
            'slug' => $slug,
            'locale' => $locale,
            'status' => $status,
            'reported_on' => (string) $dateFormatter->format($report->createdAt),
            'reviewed_on' => (string) $dateFormatter->format($report->reviewedAt ?? new DateTimeImmutable())
        ]);
    }

    /**
     * Queues the outcome of a reviewed report, when the reporter left an email address.
     */
    public function queueOutcome(Report $report): void
    {
        if ($report->email !== null) {
            $this->queuedReports[] = $report;
        }
    }

    /**
     * Hands the queued outcomes to Messenger when SMTP is enabled, and empties the queue, which a FrankenPHP worker
     *  keeps between requests.
     * @throws ExceptionInterface When the queue cannot be reached.
     */
    public function dispatchQueuedOutcomes(): void
    {
        $reports = $this->queuedReports;
        $this->queuedReports = [];

        foreach ($reports as $report) {
            if (!$this->isSmtpEnabled) {
                $this->logger->warning('SMTP is disabled: the outcome of report {id} is not emailed.', [
                    'id' => $report->id->toRfc4122()
                ]);

                continue;
            }

            $this->bus->dispatch(new SendReportOutcome($report->id));
        }
    }

    /**
     * Sends the outcome of the report, read again from the database: a report deleted with its link meanwhile
     *  is not emailed. A transport failure leaves the handler, so the retry strategy of the `async` transport
     *  tries the email again; after the last attempt, Messenger moves the message to the `failed` queue, without
     *  failing the review, which is already saved.
     * @throws TransportExceptionInterface When the SMTP server refuses or cannot be reached.
     */
    #[AsMessageHandler]
    public function sendOutcome(SendReportOutcome $outcome): void
    {
        $report = $this->repository->find($outcome->reportId);

        if ($report?->email !== null) {
            $this->mailer->send($this->createEmail($report, $report->email));
        }
    }
}
