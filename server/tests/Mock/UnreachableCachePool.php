<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use RuntimeException;
use Symfony\Component\Cache\Adapter\AbstractAdapter;

/**
 * Cache pool whose server never answers, as Valkey when it is down: every operation fails
 *  the way the Redis adapter does, and AbstractAdapter turns the failure into a miss and a warning.
 */
final class UnreachableCachePool extends AbstractAdapter
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Fails as an unreachable server.
     * @throws RuntimeException
     */
    private static function fail(): never
    {
        throw new RuntimeException('Connection refused');
    }

    protected function doFetch(array $ids): iterable
    {
        self::fail();
    }

    protected function doHave(string $id): bool
    {
        self::fail();
    }

    protected function doClear(string $namespace): bool
    {
        self::fail();
    }

    protected function doDelete(array $ids): bool
    {
        self::fail();
    }

    protected function doSave(array $values, int $lifetime): array|bool
    {
        self::fail();
    }
}
