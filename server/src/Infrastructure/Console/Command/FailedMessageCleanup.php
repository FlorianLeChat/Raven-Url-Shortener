<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

/**
 * Daily task deleting the messages that stayed in the `failed` queue for more than RETENTION_DAYS days
 *  (see `config/packages/messenger.php`): an event or an email that an unexpected error stopped is worth retrying
 *  for a while, not kept forever with the copy of its link. Messenger already logged the error at `critical`
 *  when the message entered the queue.
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:failed-messages-cleanup', 'Deletes the failed messages kept for more than 30 days.')]
final class FailedMessageCleanup extends Command
{
    /**
     * Days a message stays in the `failed` queue.
     */
    private const int RETENTION_DAYS = 30;

    /**
     * @param ListableReceiverInterface $failedTransport The `failed` queue.
     */
    public function __construct(private readonly ListableReceiverInterface $failedTransport)
    {
        parent::__construct();
    }

    /**
     * Deletes each message whose last move to the `failed` queue is older than the retention.
     *
     * A message the serializer cannot decode, such as one encrypted before a change of `ENCRYPTION_KEY`, can never
     *  be retried: the Doctrine receiver deletes it whatever its age and throws, which stops the reading of the queue.
     *  The reading then starts over, so that one unreadable message does not hold back the purge of the others.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = new DateTimeImmutable(sprintf('-%d days', self::RETENTION_DAYS));
        $expired = 0;
        $unreadable = 0;

        do {
            try {
                foreach ($this->failedTransport->all() as $envelope) {
                    $failedAt = $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt();

                    if ($failedAt !== null && $failedAt < $limit) {
                        $this->failedTransport->reject($envelope);
                        $expired++;
                    }
                }

                $isQueueRead = true;
            } catch (MessageDecodingFailedException) {
                $unreadable++;
                $isQueueRead = false;
            }
        } while (!$isQueueRead);

        new SymfonyStyle($input, $output)->success(
            sprintf('Deleted %d failed message(s) and %d unreadable message(s).', $expired, $unreadable)
        );

        return Command::SUCCESS;
    }
}
