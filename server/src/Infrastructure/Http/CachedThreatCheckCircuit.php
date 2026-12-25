<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Log\LoggerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use App\Domain\Link\Port\ThreatCheckCircuit;

/**
 * Counts the checks Google Safe Browsing left without an answer in the cache the replicas share, and pauses the checks
 *  for PAUSE_SECONDS once MAX_OUTAGES came in a row. The first check after a pause tries Google again: another failure
 *  starts a new pause at once, an answer clears the count.
 * It uses the pool of the rate limiters, in Valkey then in the database in production. When both are down the count reads
 *  empty, so the checks go on.
 *
 * @author Claude
 */
final readonly class CachedThreatCheckCircuit implements ThreatCheckCircuit
{
    /**
     * Failures in a row that pause the checks.
     *
     * @author Claude
     */
    public const int MAX_OUTAGES = 3;

    /**
     * Length of a pause.
     *
     * @author Claude
     */
    public const int PAUSE_SECONDS = 60;

    /**
     * Seconds the count is kept after the last failure.
     *
     * @author Claude
     */
    private const int COUNT_SECONDS = 3600;

    /**
     * Cache entry holding the count of failures.
     *
     * @author Claude
     */
    private const string COUNT_KEY = 'threat_check_outages';

    /**
     * Cache entry present during a pause.
     *
     * @author Claude
     */
    public const string PAUSE_KEY = 'threat_check_pause';

    public function __construct(
        private LoggerInterface $logger,
        private CacheItemPoolInterface $cache
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function isPaused(): bool
    {
        return $this->cache->hasItem(self::PAUSE_KEY);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function recordOutage(): void
    {
        $item = $this->cache->getItem(self::COUNT_KEY);
        $previous = $item->get();
        $count = (is_int($previous) ? $previous : 0) + 1;

        $this->cache->save($item->set($count)->expiresAfter(self::COUNT_SECONDS));

        if ($count < self::MAX_OUTAGES) {
            return;
        }

        $pause = $this->cache->getItem(self::PAUSE_KEY);

        $this->cache->save($pause->set(true)->expiresAfter(self::PAUSE_SECONDS));
        $this->logger->warning('Google Safe Browsing checks are paused for {seconds} seconds.', [
            'seconds' => self::PAUSE_SECONDS,
            'failures' => $count
        ]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function recordAnswer(): void
    {
        if ($this->cache->hasItem(self::COUNT_KEY)) {
            $this->cache->deleteItem(self::COUNT_KEY);
        }
    }
}
