<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use Closure;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Link\Exception\TooManyLinksToSite;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Infrastructure\Security\DailySiteLinkLimiter;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of DailySiteLinkLimiter, with limits of 2 links per client and 3 per site to reach them quickly.
 *
 * @author Claude
 */
final class DailySiteLinkLimiterTest extends TestCase
{
    /**
     * Makes sure the attempt is refused with the message of the key.
     *
     * @param Closure(string): void $attempt
     *
     * @author Claude
     */
    private static function assertRefused(string $translationKey, Closure $attempt): void
    {
        try {
            $attempt('example.com');
            self::fail('A site receives more links than its limit.');
        } catch (TooManyLinksToSite $exception) {
            self::assertSame($translationKey, $exception->getMessage());
            self::assertGreaterThan(0, $exception->retryAfter);
        }
    }

    public function testLimits(): void
    {
        $request = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.1']);
        $policy = ['policy' => 'sliding_window', 'interval' => '1 day'];
        $storage = new InMemoryStorage();
        $limiter = new DailySiteLinkLimiter(
            new RequestStack([$request]),
            new RateLimiterFactory(['id' => 'site', 'limit' => 3] + $policy, $storage),
            new RateLimiterFactory(['id' => 'client', 'limit' => 2] + $policy, $storage)
        );

        $limiter->check('example.com');
        $limiter->consume('example.com');
        $limiter->consume('example.com');

        self::assertRefused('too_many_client_links_to_site', $limiter->check(...));
        self::assertRefused('too_many_client_links_to_site', $limiter->consume(...));

        $request->server->set('REMOTE_ADDR', '203.0.113.2');
        $limiter->consume('example.com');

        self::assertRefused('too_many_links_to_site', $limiter->check(...));
        self::assertRefused('too_many_links_to_site', $limiter->consume(...));

        $limiter->check('example.org');
    }
}
