<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Infrastructure\Security\LinkPasswordGuard;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Domain\Link\Exception\TooManyPasswordChecks;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Domain\Link\Exception\TooManyPasswordAttempts;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of LinkPasswordGuard, with limits of 2 or 3 passwords to reach them quickly.
 */
final class LinkPasswordGuardTest extends TestCase
{
    public function testLinkLimitAcrossClients(): void
    {
        $policy = ['policy' => 'sliding_window', 'interval' => '15 minutes'];
        $requestStack = new RequestStack();
        $guard = new LinkPasswordGuard(
            new RateLimiterFactory(['id' => 'check', 'limit' => 10] + $policy, new InMemoryStorage()),
            new RateLimiterFactory(['id' => 'client', 'limit' => 10] + $policy, new InMemoryStorage()),
            new RateLimiterFactory(['id' => 'link', 'limit' => 2] + $policy, new InMemoryStorage()),
            $requestStack
        );

        $link = new Link();

        foreach (['203.0.113.1', '203.0.113.2'] as $address) {
            $requestStack->push(Request::create('/', server: ['REMOTE_ADDR' => $address]));
            $guard->check($link);
            $guard->recordFailure($link);
            $requestStack->pop();
        }

        $this->expectException(TooManyPasswordAttempts::class);
        $this->expectExceptionMessage('password.too_many_attempts');

        $requestStack->push(Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.3']));
        $guard->check($link);
    }

    /**
     * Counts the passwords accepted among 4 sent by the request, each to another link and none of them wrong, with a
     *  limit of 3 per client.
     *
     * @author Claude
     */
    private static function countChecks(Request $request): int
    {
        $checks = 0;
        $policy = ['policy' => 'sliding_window', 'interval' => '1 minute'];
        $requestStack = new RequestStack();
        $guard = new LinkPasswordGuard(
            new RateLimiterFactory(['id' => 'check', 'limit' => 3] + $policy, new InMemoryStorage()),
            new RateLimiterFactory(['id' => 'client', 'limit' => 10] + $policy, new InMemoryStorage()),
            new RateLimiterFactory(['id' => 'link', 'limit' => 10] + $policy, new InMemoryStorage()),
            $requestStack
        );

        $requestStack->push($request);

        for ($index = 0; $index < 4; $index++) {
            try {
                $guard->check(new Link());
                $checks++;
            } catch (TooManyPasswordChecks $exception) {
                self::assertGreaterThan(0, $exception->retryAfter);
            }
        }

        return $checks;
    }

    public function testCheckLimitAcrossLinks(): void
    {
        self::assertSame(3, self::countChecks(Request::create('/')));
    }

    public function testCheckLimitBypass(): void
    {
        $request = Request::create('/');
        $request->attributes->set(AccessKeyListener::CAPABILITIES, [AccessKeyCapability::RateLimitBypass->value]);

        self::assertSame(4, self::countChecks($request));
    }
}
