<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\EntityManagerInterface;
use App\Infrastructure\Mailer\EmailRenderer;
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
 * Daily task emailing the administrator the number of reports waiting for a review, in the default locale of the API.
 *
 * @author Florian Trayon
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:reports-summary', 'Creates a summary of user reports and sends it by email.')]
final class UserReportSummary extends Command
{
    /**
     * @param bool $isSmtpEnabled Whether emails can be sent (`SMTP_ENABLED`).
     * @param string $smtpUsername Address receiving the summary, which is also the SMTP account (`SMTP_USERNAME`).
     * @param string $locale Language of the summary (`kernel.default_locale`).
     *
     * @author Florian Trayon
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
     * Builds the summary email for the given number of reports.
     *
     * @author Florian Trayon
     */
    private function createEmail(int $count): Email
    {
        $subject = $this->translator->trans('summary.subject', ['%count%' => $count], 'emails', $this->locale);

        return $this->renderer->create(new Address($this->smtpUsername), $subject, 'reports_summary', [
            'count' => $count,
            'locale' => $this->locale
        ]);
    }

    /**
     * Sends the email and turns a transport failure into a failed command.
     * @return int `Command::SUCCESS` or `Command::FAILURE`.
     *
     * @author Florian Trayon
     */
    private function sendEmail(Email $email, SymfonyStyle $io): int
    {
        try {
            $this->mailer->send($email);

            $io->success('Email sent successfully.');

            return Command::SUCCESS;
        } catch (TransportExceptionInterface $error) {
            $io->error(sprintf('Failed to send email: %s', $error->getMessage()));

            return Command::FAILURE;
        }
    }

    /**
     * Sends the summary only when pending reports exist and SMTP is enabled. Neither case fails the command.
     * Reviewed reports are left out: they no longer wait for an administrator.
     *
     * @author Florian Trayon
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $repository = $this->entityManager->getRepository(Report::class);
        $count = $repository->count(['status' => ReportStatus::Pending]);

        if ($count === 0) {
            $output->writeln('No user reports found.');
            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);
        $io->title(sprintf('Summary of %d user report(s)', $count));

        if (!$this->isSmtpEnabled) {
            $io->error('SMTP is disabled.');
            return Command::SUCCESS;
        }

        return $this->sendEmail($this->createEmail($count), $io);
    }
}
