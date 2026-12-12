<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use App\Domain\Link\Entity\LinkApiKey;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\LinkApiKeyRepository;

/**
 * Daily task erasing the reminder addresses left unconfirmed for LinkApiKey::REMINDER_CONFIRMATION_DAYS, with their
 *  language and their token: an address nobody confirmed may belong to someone who never asked for the reminders.
 *  A confirmed address is kept as long as its key.
 *
 * @author Claude
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:reminder-emails-cleanup', 'Erases the reminder emails left unconfirmed.')]
final class ReminderEmailCleanup extends Command
{
    public function __construct(private readonly LinkApiKeyRepository $repository)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $requestedBefore = new DateTimeImmutable(sprintf('-%d days', LinkApiKey::REMINDER_CONFIRMATION_DAYS));

        $erased = $this->repository->createQueryBuilder('apiKey')
            ->update()
            ->set('apiKey.reminderEmail', 'NULL')
            ->set('apiKey.reminderLocale', 'NULL')
            ->set('apiKey.reminderToken', 'NULL')
            ->set('apiKey.reminderRequestedAt', 'NULL')
            ->where('apiKey.reminderConfirmedAt IS NULL')
            ->andWhere('apiKey.reminderRequestedAt < :requestedBefore')
            ->setParameter('requestedBefore', $requestedBefore, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->execute();

        new SymfonyStyle($input, $output)->success(
            sprintf('Erased %d unconfirmed reminder email(s).', is_int($erased) ? $erased : 0)
        );

        return Command::SUCCESS;
    }
}
