<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\Security\RateLimiterLockFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of RateLimiterLockFactory on the lock files of the temporary folder.
 *
 * @author Claude
 */
final class RateLimiterLockFactoryTest extends TestCase
{
    /**
     * Two resources of the same file exclude each other, until the first one is released.
     */
    public function testSharedFiles(): void
    {
        $factory = new RateLimiterLockFactory();
        $files = [];

        $findFile = static fn (int $client): int => crc32('read_api-' . $client) % RateLimiterLockFactory::FILES;

        for ($client = 0; !isset($files[$findFile($client)]); $client++) {
            $files[$findFile($client)] = $client;
        }

        $first = $factory->createLock('read_api-' . $files[$findFile($client)]);
        $second = $factory->createLock('read_api-' . $client);

        self::assertTrue($first->acquire());
        self::assertFalse($second->acquire());

        $first->release();

        self::assertTrue($second->acquire());

        $second->release();
    }

    /**
     * The clients leave neither their address in a file name nor more files than expected.
     */
    public function testFileNames(): void
    {
        $limiters = new RateLimiterFactory(
            ['id' => 'lock_test', 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 minute'],
            new InMemoryStorage(),
            new RateLimiterLockFactory()
        );

        for ($host = 0; $host < 300; $host++) {
            $limiter = $limiters->create(sprintf('203.0.%d.%d', $host % 3, $host % 256));

            self::assertTrue($limiter->consume()->isAccepted());
        }

        $folder = sys_get_temp_dir();
        $files = glob($folder . '/sf.rate-limiter-*.lock') ?: [];

        self::assertNotEmpty($files);
        self::assertLessThanOrEqual(RateLimiterLockFactory::FILES, count($files));
        self::assertSame([], glob($folder . '/sf.lock_test*.lock'));
    }
}
