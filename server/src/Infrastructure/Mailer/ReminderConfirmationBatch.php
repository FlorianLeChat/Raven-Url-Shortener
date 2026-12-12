<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use App\Domain\Shared\SecretKey;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Remembers, for BATCH_SECONDS, the token of the confirmation of an address waiting to be sent, so the keys set to
 *  the same address meanwhile share it (see ReminderEmailMailer). The cache is shared by the replicas, and holds the
 *  hash of the address, never the address itself.
 *
 * @author Claude
 */
final readonly class ReminderConfirmationBatch
{
    /**
     * Seconds a confirmation waits before it is sent, for the other links shortened with the same address to join it.
     */
    public const int BATCH_SECONDS = 120;

    public function __construct(private CacheItemPoolInterface $cache)
    {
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
     * Opens the batch of the address with the token hash of its confirmation.
     * @throws InvalidArgumentException
     *
     * @author Claude
     */
    public function open(string $email, string $tokenHash): void
    {
        $item = $this->cache->getItem(self::getKey($email));

        $this->cache->save($item->set($tokenHash)->expiresAfter(self::BATCH_SECONDS));
    }
}
