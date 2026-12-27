<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Lock\SharedLockInterface;

/**
 * Locks of the windows of the rate limiters, held for the length of one read and write. Each lock is a file that
 *  FlockStore never deletes and names after its resource, here the address of a client: the windows share a fixed
 *  number of files instead, whose names say nothing. Two clients on the same file only wait for each other for that
 *  instant.
 * A limiter never takes a lock while it holds another, so sharing a file cannot block a request on itself.
 *
 * @author Claude
 */
final class RateLimiterLockFactory extends LockFactory
{
    /**
     * Files shared by the windows, many more than the requests handled at once.
     *
     * @author Claude
     */
    public const int FILES = 256;

    public function __construct()
    {
        parent::__construct(new FlockStore());
    }

    /**
     * Creates the lock of the file the resource falls on.
     *
     * @author Claude
     */
    public function createLock(string $resource, ?float $ttl = 300.0, bool $autoRelease = true): SharedLockInterface
    {
        return parent::createLock(sprintf('rate-limiter-%d', crc32($resource) % self::FILES), $ttl, $autoRelease);
    }
}
