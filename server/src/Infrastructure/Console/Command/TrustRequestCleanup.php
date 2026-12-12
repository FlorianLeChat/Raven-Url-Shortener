<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use App\Domain\Trust\Enum\TrustRequestStatus;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\DoctrineTrustRequestRepository;

/**
 * Daily task deleting a reviewed trust request RETENTION_DAYS days after its review. A pending request is kept
 *  whatever its age: it still waits for the administrator.
 *
 * @author Claude
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:trust-requests-cleanup', 'Deletes the old reviewed trust requests.')]
final class TrustRequestCleanup extends Command
{
    /**
     * Days a reviewed request is kept after its review.
     */
    private const int RETENTION_DAYS = 365;

    public function __construct(private readonly DoctrineTrustRequestRepository $repository)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $deleted = $this->repository->createQueryBuilder('request')
            ->delete()
            ->where('request.status != :pending')
            ->andWhere('request.reviewedAt < :reviewedBefore')
            ->setParameter('pending', TrustRequestStatus::Pending->value)
            ->setParameter(
                'reviewedBefore',
                new DateTimeImmutable(sprintf('-%d days', self::RETENTION_DAYS)),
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
