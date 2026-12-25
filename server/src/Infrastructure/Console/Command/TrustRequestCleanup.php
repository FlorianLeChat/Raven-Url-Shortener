<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use App\Domain\Trust\Enum\TrustRequestStatus;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\DoctrineTrustRequestRepository;

/**
 * Daily task deleting a reviewed trust request once the days the administrator sets have passed since its review (see
 *  TrustRequestSettings). A pending request is kept whatever its age: it still waits for the administrator.
 *
 * @author Claude
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:trust-requests-cleanup', 'Deletes the old reviewed trust requests.')]
final class TrustRequestCleanup extends Command
{
    public function __construct(
        private readonly DoctrineTrustRequestRepository $repository,
        private readonly InstanceSettingsRepository $settings
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $retentionDays = $this->settings->get()->trustRequests->retentionDays;
        $deleted = $this->repository->createQueryBuilder('request')
            ->delete()
            ->where('request.status != :pending')
            ->andWhere('request.reviewedAt < :reviewedBefore')
            ->setParameter('pending', TrustRequestStatus::Pending->value)
            ->setParameter(
                'reviewedBefore',
                new DateTimeImmutable()->setTimestamp(time() - $retentionDays * 86_400),
                Types::DATETIMETZ_IMMUTABLE
            )
            ->getQuery()
            ->execute();

        new SymfonyStyle($input, $output)->success(
            sprintf('Deleted %d reviewed trust request(s).', is_int($deleted) ? $deleted : 0)
        );

        return Command::SUCCESS;
    }
}
