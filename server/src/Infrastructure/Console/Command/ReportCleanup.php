<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use App\Domain\Report\Enum\ReportStatus;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\DoctrineReportRepository;

/**
 * Daily task applying the retention of the reports the administrator sets (see ReportSettings): the email address of a
 *  reporter is erased some days after the review, once the outcome email and its retries are done, and a reviewed
 *  report is deleted later. A pending report is kept whatever its age: it still waits for the administrator.
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:reports-cleanup', 'Erases the reporter emails and deletes the old reviewed reports.')]
final class ReportCleanup extends Command
{
    public function __construct(
        private readonly DoctrineReportRepository $repository,
        private readonly InstanceSettingsRepository $settings
    ) {
        parent::__construct();
    }

    /**
     * Erases the email addresses of the reports reviewed before the date.
     * @return int Number of email addresses erased.
     */
    private function eraseEmails(DateTimeImmutable $reviewedBefore): int
    {
        $erased = $this->repository->createQueryBuilder('report')
            ->update()
            ->set('report.email', 'NULL')
            ->where('report.status != :pending')
            ->andWhere('report.reviewedAt < :reviewedBefore')
            ->andWhere('report.email IS NOT NULL')
            ->setParameter('pending', ReportStatus::Pending->value)
            ->setParameter('reviewedBefore', $reviewedBefore, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->execute();

        return is_int($erased) ? $erased : 0;
    }

    /**
     * Deletes the reports reviewed before the date.
     * @return int Number of reports deleted.
     */
    private function deleteReports(DateTimeImmutable $reviewedBefore): int
    {
        $deleted = $this->repository->createQueryBuilder('report')
            ->delete()
            ->where('report.status != :pending')
            ->andWhere('report.reviewedAt < :reviewedBefore')
            ->setParameter('pending', ReportStatus::Pending->value)
            ->setParameter('reviewedBefore', $reviewedBefore, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->execute();

        return is_int($deleted) ? $deleted : 0;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $reports = $this->settings->get()->links->reports;
        $now = new DateTimeImmutable();
        $deleted = $this->deleteReports($now->setTimestamp(time() - $reports->retentionDays * 86_400));
        $erased = $this->eraseEmails($now->setTimestamp(time() - $reports->emailDays * 86_400));

        new SymfonyStyle($input, $output)->success(
            sprintf('Deleted %d reviewed report(s) and erased %d reporter email(s).', $deleted, $erased)
        );

        return Command::SUCCESS;
    }
}
