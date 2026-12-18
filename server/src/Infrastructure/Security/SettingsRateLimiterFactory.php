<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Sliding window limiter of one minute whose limit is a setting of the instance (see RateLimitSettings), read each
 *  time a limiter is created, so a change of the administrator applies to the next request without a restart.
 *  The windows stay in the same storage whatever the limit: lowering it applies to the requests already counted.
 * A limit of 0, which only the webhooks of the links accept, never reaches the factory: LinkDestinationGuard then
 *  skips the limiter.
 *
 * @see https://symfony.com/doc/current/rate_limiter.html
 *
 * @author Claude
 */
final readonly class SettingsRateLimiterFactory implements RateLimiterFactoryInterface
{
    public function __construct(
        private RateLimit $rateLimit,
        private InstanceSettingsRepository $settings,
        private StorageInterface $storage,
        private LockFactory $lockFactory
    ) {
    }

    /**
     * Creates the limiter of the key with the current limit of the instance.
     *
     * @author Claude
     */
    public function create(?string $key = null): LimiterInterface
    {
        $factory = new RateLimiterFactory([
            'id' => $this->rateLimit->value,
            'policy' => 'sliding_window',
            'limit' => $this->rateLimit->limitIn($this->settings->get()->rateLimits),
            'interval' => '1 minute'
        ], $this->storage, $this->lockFactory);

        return $factory->create($key);
    }
}
