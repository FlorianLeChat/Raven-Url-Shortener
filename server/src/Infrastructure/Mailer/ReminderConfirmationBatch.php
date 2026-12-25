<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use App\Domain\Shared\SecretKey;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Remembers, for BATCH_SECONDS, the token of the confirmation of an address waiting to be sent, so the keys set to
 *  the same address meanwhile share it (see ReminderEmailMailer). The cache is shared by the replicas, and holds the
 *  hash of the address, never the address itself.
 * A mailbox receives one confirmation a day, whatever the links and the keys that name it.
 *
 * @author Claude
 */
final readonly class ReminderConfirmationBatch
{
    /**
     * Seconds a confirmation waits before it is sent, for the other links shortened with the same address to join it.
     */
    public const int BATCH_SECONDS = 120;

    public function __construct(
        private CacheItemPoolInterface $cache,
        private RateLimiterFactoryInterface $confirmationLimiter
    ) {
    }

    /**
     * Limiter of the confirmations sent to the mailbox of the address: its case and what follows a `+` are left out,
     *  since `owner+1@example.com` reaches the same person.
     *
     * @author Claude
     */
    private function getLimiter(string $email): LimiterInterface
    {
        $mailbox = (string) preg_replace('/\+.*(?=@)/', '', mb_strtolower($email));

        return $this->confirmationLimiter->create(SecretKey::hash($mailbox));
    }

    /**
     * Key of the cache entry of an address, whatever its case.
     *
     * @author Claude
     */
    private static function getKey(string $email): string
    {
        return 'reminder_confirmation_' . SecretKey::hash(mb_strtolower($email));
    }

    /**
     * Delay of the email of a confirmation: the time the batch stays open.
     *
     * @author Claude
     */
    public static function createDelay(): DelayStamp
    {
        return new DelayStamp(self::BATCH_SECONDS * 1000);
    }

    /**
     * Finds the token hash of the confirmation of the address waiting to be sent, if any.
     * @throws InvalidArgumentException
     *
     * @author Claude
     */
    public function find(string $email): ?string
    {
        $tokenHash = $this->cache->getItem(self::getKey($email))->get();

        return is_string($tokenHash) ? $tokenHash : null;
    }

    /**
     * Tells whether the mailbox of the address has not received its confirmation of the day, without counting one.
     *
     * @author Claude
     */
    public function canOpen(string $email): bool
    {
        return $this->getLimiter($email)->consume(0)->getRemainingTokens() > 0;
    }

    /**
     * Opens the batch of the address with the token hash of its confirmation, counted as the one of the day.
     * @throws InvalidArgumentException
     *
     * @author Claude
     */
    public function open(string $email, string $tokenHash): void
    {
        $item = $this->cache->getItem(self::getKey($email));

        $this->cache->save($item->set($tokenHash)->expiresAfter(self::BATCH_SECONDS));
        $this->getLimiter($email)->consume();
    }
}
