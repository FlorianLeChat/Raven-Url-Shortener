<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\Link\Exception\TooManyThreatChecks;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\Security\ClientThreatCheckLimiter;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of ClientThreatCheckLimiter, with a limit of 2 checks per client to reach it quickly.
 *
 * @author Claude
 */
final class ClientThreatCheckLimiterTest extends TestCase
{
    /**
     * Counts the checks accepted among 3 sent by each request in turn.
     *
     * @author Claude
     */
    private static function countAccepted(Request ...$requests): int
    {
        $accepted = 0;
        $requestStack = new RequestStack();
        $policy = ['id' => 'client', 'policy' => 'sliding_window', 'limit' => 2, 'interval' => '1 day'];
        $limiter = new ClientThreatCheckLimiter($requestStack, new RateLimiterFactory($policy, new InMemoryStorage()));

        foreach ($requests as $request) {
            $requestStack->push($request);

            for ($index = 0; $index < 3; $index++) {
                try {
                    $limiter->consume();
                    $accepted++;
                } catch (TooManyThreatChecks $exception) {
                    self::assertGreaterThan(0, $exception->retryAfter);
                }
            }

            $requestStack->pop();
        }

        return $accepted;
    }

    public function testLimitPerClient(): void
    {
        $first = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.1']);
        $second = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.2']);

        self::assertSame(4, self::countAccepted($first, $second, $first));
    }

    public function testBypass(): void
    {
        $request = Request::create('/');
        $request->attributes->set(AccessKeyListener::CAPABILITIES, [AccessKeyCapability::RateLimitBypass->value]);

        self::assertSame(3, self::countAccepted($request));
    }
}
