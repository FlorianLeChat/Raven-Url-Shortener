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
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\DoctrineVisitCountRepository;

/**
 * Daily task applying the retention of the statistics: the visits of a day are deleted RETENTION_DAYS days later,
 *  once no period of the statistics covers that day any more (see Period).
 *
 * @author Claude
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:visits-cleanup', 'Deletes the visit statistics older than a year.')]
final class VisitCountCleanup extends Command
{
    /**
     * Days the visits of a day are kept.
     */
    private const int RETENTION_DAYS = 365;

    public function __construct(private readonly DoctrineVisitCountRepository $repository)
    {
        parent::__construct();
    }

    /**
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $deleted = $this->repository->deleteBefore($today->modify(sprintf('-%d days', self::RETENTION_DAYS)));

        new SymfonyStyle($input, $output)->success(sprintf('Deleted %d visit count(s).', $deleted));

        return Command::SUCCESS;
    }
}
