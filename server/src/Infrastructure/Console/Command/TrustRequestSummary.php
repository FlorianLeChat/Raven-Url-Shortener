<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Trust\Entity\TrustRequest;
use App\Infrastructure\Mailer\EmailRenderer;
use App\Domain\Trust\Enum\TrustRequestStatus;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Daily task emailing the administrator the number of trust requests waiting for a review, in the default locale
 *  of the API, as UserReportSummary does for the reports.
 *
 * @author Claude
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:trust-requests-summary', 'Creates a summary of the trust requests and sends it by email.')]
final class TrustRequestSummary extends Command
{
    /**
     * @param bool $isSmtpEnabled Whether emails can be sent (`SMTP_ENABLED`).
     * @param string $smtpUsername Address receiving the summary, which is also the SMTP account (`SMTP_USERNAME`).
     * @param string $locale Language of the summary (`kernel.default_locale`).
     */
    public function __construct(
        private readonly bool $isSmtpEnabled,
        private readonly string $smtpUsername,
        private readonly string $locale,
        private readonly MailerInterface $mailer,
        private readonly EmailRenderer $renderer,
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    /**
     * Builds the summary email for the given number of requests.
     *
     * @author Claude
     */
    private function createEmail(int $count): Email
    {
        $subject = $this->translator->trans('trust_summary.subject', ['%count%' => $count], 'emails', $this->locale);

        return $this->renderer->create(new Address($this->smtpUsername), $subject, 'trust_requests_summary', [
            'count' => $count,
            'locale' => $this->locale
        ]);
    }

    /**
     * Sends the summary only when pending requests exist and SMTP is enabled. Neither case fails the command;
     *  a transport failure does.
     *
     * @author Claude
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $repository = $this->entityManager->getRepository(TrustRequest::class);
        $count = $repository->count(['status' => TrustRequestStatus::Pending]);

        if ($count === 0) {
            $output->writeln('No trust requests found.');

            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);
        $io->title(sprintf('Summary of %d trust request(s)', $count));

        if (!$this->isSmtpEnabled) {
            $io->error('SMTP is disabled.');

            return Command::SUCCESS;
        }

        try {
            $this->mailer->send($this->createEmail($count));
        } catch (TransportExceptionInterface $error) {
            $io->error(sprintf('Failed to send email: %s', $error->getMessage()));

            return Command::FAILURE;
        }

        $io->success('Email sent successfully.');

        return Command::SUCCESS;
    }
}
