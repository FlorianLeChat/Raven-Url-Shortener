<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeZone;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Daily task deleting the messages that stayed in the `failed` queue for more than RETENTION_DAYS days
 *  (see `config/packages/messenger.php`): an event or an email that an unexpected error stopped is worth retrying
 *  for a while, not kept forever with the copy of its link. Messenger already logged the error at `critical`
 *  when the message entered the queue.
 * One query deletes them without reading any, so the memory used does not grow with the queue, and a message the
 *  serializer cannot decode, such as one encrypted before a change of `ENCRYPTION_KEY`, leaves with the others.
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:failed-messages-cleanup', 'Deletes the failed messages kept for more than 30 days.')]
final class FailedMessageCleanup extends Command
{
    /**
     * Days a message stays in the `failed` queue.
     */
    private const int RETENTION_DAYS = 30;

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    /**
     * Deletes each message whose last move to the `failed` queue is older than the retention. Each move inserts a new
     *  row, whose `created_at` Messenger writes in UTC.
     * @throws Exception When the database cannot be reached.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = new DateTimeImmutable(sprintf('-%d days', self::RETENTION_DAYS), new DateTimeZone('UTC'));

        $count = $this->connection->executeStatement(
            'DELETE FROM messenger_messages WHERE queue_name = :queue AND created_at < :limit',
            ['queue' => 'failed', 'limit' => $limit],
            ['limit' => Types::DATETIME_IMMUTABLE]
        );

        new SymfonyStyle($input, $output)->success(sprintf('Deleted %d failed message(s).', $count));

        return Command::SUCCESS;
    }
}
