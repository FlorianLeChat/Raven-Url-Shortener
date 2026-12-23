<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Symfony\Component\Mime\Email;
use App\Domain\Report\Enum\ReportStatus;
use App\Domain\Report\Enum\ReportSource;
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
use App\Infrastructure\Persistence\Repository\DoctrineReportRepository;

/**
 * Daily task emailing the administrator the number of reports waiting for a review, in the default locale of the API,
 *  and the slugs of the links Google Safe Browsing suspects among them (see LinkThreatScan).
 *
 * @author Florian Trayon
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:reports-summary', 'Creates a summary of user reports and sends it by email.')]
final class UserReportSummary extends Command
{
    /**
     * Most suspected links the email names: the others are only counted.
     *
     * @author Claude
     */
    private const int MAX_SUSPECTED_SLUGS = 20;

    /**
     * @param string $locale Language of the summary (`kernel.default_locale`).
     *
     * @author Florian Trayon
     */
    public function __construct(
        private readonly string $locale,
        private readonly MailerInterface $mailer,
        private readonly EmailRenderer $renderer,
        private readonly TranslatorInterface $translator,
        private readonly DoctrineReportRepository $repository
    ) {
        parent::__construct();
    }

    /**
     * Joins the slugs of the suspected links with commas, followed by how many more wait. Empty when there is none.
     *
     * @author Claude
     */
    private function listSuspectedSlugs(): string
    {
        $count = $this->repository->count([
            'status' => ReportStatus::Pending,
            'source' => ReportSource::SafeBrowsing
        ]);
        $slugs = implode(', ', $this->repository->findSuspectedSlugs(self::MAX_SUSPECTED_SLUGS));
        $hidden = $count - self::MAX_SUSPECTED_SLUGS;

        return $hidden > 0 ? sprintf('%s... (+%d)', $slugs, $hidden) : $slugs;
    }

    /**
     * Builds the summary email for the given number of reports.
     *
     * @author Florian Trayon
     */
    private function createEmail(int $count): Email
    {
        $subject = $this->translator->trans('summary.subject', ['%count%' => $count], 'emails', $this->locale);

        $recipient = $this->renderer->getAdministratorAddress();

        return $this->renderer->create($recipient, $subject, 'reports_summary', [
            'count' => $count,
            'suspected' => $this->listSuspectedSlugs(),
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
        $count = $this->repository->count(['status' => ReportStatus::Pending]);

        if ($count === 0) {
            $output->writeln('No user reports found.');
            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);
        $io->title(sprintf('Summary of %d user report(s)', $count));

        if (!$this->renderer->canSend()) {
            $io->error('SMTP is disabled.');
            return Command::SUCCESS;
        }

        return $this->sendEmail($this->createEmail($count), $io);
    }
}
