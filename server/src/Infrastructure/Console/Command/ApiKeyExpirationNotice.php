<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use DateTimeInterface;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkApiKey;
use Psr\Cache\InvalidArgumentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use App\Infrastructure\Mailer\ReminderEmailMailer;
use Symfony\Component\Console\Attribute\AsCommand;
use App\Infrastructure\Messaging\LinkEventNotifier;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use App\Infrastructure\Persistence\Repository\LinkApiKeyRepository;

/**
 * Hourly task warning the owners of the links before their API key expires: `link.api_key_expiring` once a week before
 *  the expiration and once a day before, then `link.api_key_expired` once it has passed, with the deadline of its
 *  rotation (see ManagementKeySettings). The events never carry the key. A key managing several links sends
 *  each event once, describing its oldest link and naming every slug in its details: one event a link would use up
 *  the limit of its destinations. A key whose owner confirmed a reminder address also gets the two warnings by email
 *  (see ReminderEmailMailer).
 * The cache remembers each notice sent for a key and its expiration date, so none is sent twice while a rotated key
 *  gets its own notices.
 * The keys are read by batches of BATCH_SIZE. After each one, its events and its emails are handed to Messenger and the
 *  entity manager is cleared, so the memory used does not grow with the number of keys.
 *
 * @author Claude
 */
#[AsPeriodicTask('1 hour', schedule: 'raven')]
#[AsCommand('app:api-key-expiration-notice', 'Warns the link owners before their API key expires.')]
final class ApiKeyExpirationNotice extends Command
{
    /**
     * Seconds the cache remembers a sent notice: longer than the week a key stays in the window of its first notice.
     */
    private const int NOTICE_LIFETIME = 864000;

    /**
     * Keys read at once, with their links.
     *
     * @author Claude
     */
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly LinkEventNotifier $notifier,
        private readonly ReminderEmailMailer $reminderMailer,
        private readonly LinkApiKeyRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly InstanceSettingsRepository $settings
    ) {
        parent::__construct();
    }

    /**
     * Records the notice of the key for its current expiration date.
     *
     * @param string $notice Name of the notice: `week`, `day` or `expired`.
     * @return bool Whether the notice had not been sent yet.
     * @throws InvalidArgumentException
     */
    private function markAsSent(LinkApiKey $apiKey, string $notice): bool
    {
        $isNew = false;
        $key = sprintf(
            'api_key_expiration_%s_%s_%d',
            $notice,
            $apiKey->id->toRfc4122(),
            $apiKey->expiresAt->getTimestamp()
        );

        $this->cache->get($key, static function (ItemInterface $item) use (&$isNew): bool {
            $item->expiresAfter(self::NOTICE_LIFETIME);
            $isNew = true;

            return true;
        });

        return $isNew;
    }

    /**
     * Details of the event: the slugs of the links of the key, its expiration date and, once it has passed,
     *  the deadline of its rotation.
     *
     * @return array<string, string|list<string>>
     */
    private function describe(LinkApiKey $apiKey, LinkEvent $event): array
    {
        $data = [
            'slugs' => $apiKey->getSlugs(),
            'expiresAt' => $apiKey->expiresAt->format(DateTimeInterface::ATOM)
        ];

        if ($event === LinkEvent::ApiKeyExpired) {
            $gracePeriod = $this->settings->get()->links->managementKeys->getGracePeriod();
            $data['rotationDeadline'] = $apiKey->getRotationDeadline($gracePeriod)->format(DateTimeInterface::ATOM);
        }

        return $data;
    }

    /**
     * Queues the event of each key that has not received the notice yet, and the reminder email of the warnings
     *  before the expiration.
     *
     * @param LinkApiKey[] $apiKeys
     * @throws InvalidArgumentException
     */
    private function notifyApiKeys(array $apiKeys, string $notice, LinkEvent $event): int
    {
        $count = 0;

        foreach ($apiKeys as $apiKey) {
            $link = $apiKey->getOldestLink();

            if ($link !== null && $this->markAsSent($apiKey, $notice)) {
                $this->notifier->notify($event, $link, $this->describe($apiKey, $event));

                if ($event === LinkEvent::ApiKeyExpiring) {
                    $this->reminderMailer->queueReminder($apiKey);
                }

                $count++;
            }
        }

        return $count;
    }

    /**
     * Sends the event of each key expiring after `$from`, up to `$until` included, batch after batch, until a batch
     *  comes back short.
     *
     * @throws ExceptionInterface When the queue cannot be reached.
     * @throws InvalidArgumentException
     *
     * @author Claude
     */
    private function notifyExpiringBetween(
        DateTimeImmutable $from,
        DateTimeImmutable $until,
        string $notice,
        LinkEvent $event
    ): int {
        $count = 0;
        $lastId = null;

        do {
            $apiKeys = $this->repository->findExpiringBetween($from, $until, self::BATCH_SIZE, $lastId);
            $lastId = $apiKeys === [] ? $lastId : $apiKeys[array_key_last($apiKeys)]->id;
            $count += $this->notifyApiKeys($apiKeys, $notice, $event);

            $this->notifier->dispatchQueuedEvents();
            $this->reminderMailer->dispatchQueuedEmails();
            $this->entityManager->clear();

            $batchCount = count($apiKeys);
        } while ($batchCount === self::BATCH_SIZE);

        return $count;
    }

    /**
     * Sends the notices. A key expiring within a week but more than a day ahead gets the weekly one, a key expiring
     *  within a day the daily one, and a key expired within the last two days the expired one: the windows overlap
     *  the hour between two runs many times over, so a late run still sends each notice.
     * @throws ExceptionInterface When the queue cannot be reached.
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = new DateTimeImmutable();
        $tomorrow = $now->modify('+1 day');

        $expiring = $this->notifyExpiringBetween($tomorrow, $now->modify('+7 days'), 'week', LinkEvent::ApiKeyExpiring)
            + $this->notifyExpiringBetween($now, $tomorrow, 'day', LinkEvent::ApiKeyExpiring);
        $expired = $this->notifyExpiringBetween($now->modify('-2 days'), $now, 'expired', LinkEvent::ApiKeyExpired);

        $io->success(sprintf('Sent %d expiring and %d expired API key event(s).', $expiring, $expired));

        return Command::SUCCESS;
    }
}
