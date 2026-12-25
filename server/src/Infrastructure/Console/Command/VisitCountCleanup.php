<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeZone;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\DoctrineVisitCountRepository;

/**
 * Daily task applying the retention of the statistics: the visits of a day are deleted once the administrator's
 *  retention is over (see StatisticsSettings).
 *
 * @author Claude
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:visits-cleanup', 'Deletes the visit statistics past their retention, a year by default.')]
final class VisitCountCleanup extends Command
{
    public function __construct(
        private readonly DoctrineVisitCountRepository $repository,
        private readonly InstanceSettingsRepository $settings
    ) {
        parent::__construct();
    }

    /**
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $retentionDays = $this->settings->get()->links->statistics->retentionDays;
        $firstDay = $today->setTimestamp($today->getTimestamp() - $retentionDays * 86_400);
        $deleted = $this->repository->deleteBefore($firstDay);

        new SymfonyStyle($input, $output)->success(sprintf('Deleted %d visit count(s).', $deleted));

        return Command::SUCCESS;
    }
}
