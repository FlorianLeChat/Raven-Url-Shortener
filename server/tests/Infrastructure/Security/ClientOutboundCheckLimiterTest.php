<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Domain\Link\Exception\TooManyOutboundChecks;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\Security\ClientOutboundCheckLimiter;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of ClientOutboundCheckLimiter, with limits of 2 checks per client and 3 per block to reach them quickly.
 *
 * @author Claude
 */
final class ClientOutboundCheckLimiterTest extends TestCase
{
    /**
     * Creates the limiter of the requests of the stack.
     *
     * @author Claude
     */
    private static function createLimiter(RequestStack $requestStack): ClientOutboundCheckLimiter
    {
        $storage = new InMemoryStorage();
        $createFactory = static fn (string $id, int $limit): RateLimiterFactory => new RateLimiterFactory(
            ['id' => $id, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => '1 day'],
            $storage
        );

        return new ClientOutboundCheckLimiter(
            $requestStack,
            $createFactory('url', 2),
            $createFactory('url_block', 3),
            $createFactory('destination', 2),
            $createFactory('destination_block', 3)
        );
    }

    /**
     * Counts the checks accepted among 3 sent in turn by each request, first to target URLs, then to destinations.
     *
     * @return array{int, int}
     *
     * @author Claude
     */
    private static function countAccepted(Request ...$requests): array
    {
        $accepted = [0, 0];
        $requestStack = new RequestStack();
        $limiter = self::createLimiter($requestStack);

        foreach ($requests as $request) {
            $requestStack->push($request);

            foreach ([$limiter->consumeUrl(...), $limiter->consumeDestination(...)] as $kind => $consume) {
                for ($check = 0; $check < 3; $check++) {
                    try {
                        $consume();
                        $accepted[$kind]++;
                    } catch (TooManyOutboundChecks $exception) {
                        self::assertGreaterThan(0, $exception->retryAfter);
                    }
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

        self::assertSame([4, 4], self::countAccepted($first, $second, $first));
    }

    public function testLimitPerBlock(): void
    {
        $first = Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:1::1']);
        $second = Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:2::1']);

        self::assertSame([3, 3], self::countAccepted($first, $second));
    }

    public function testEmailDomains(): void
    {
        $requestStack = new RequestStack();
        $limiter = self::createLimiter($requestStack);
        $admin = Request::create('/');
        $admin->attributes->set(AdminApiKeyListener::IS_ADMIN, true);

        for ($check = 0; $check < 3; $check++) {
            $limiter->consumeEmailDomain();
        }

        $requestStack->push($admin);

        for ($check = 0; $check < 3; $check++) {
            $limiter->consumeEmailDomain();
        }

        $requestStack->pop();
        $requestStack->push(Request::create('/'));

        $limiter->consumeDestination();
        $limiter->consumeEmailDomain();

        $this->expectException(TooManyOutboundChecks::class);

        $limiter->consumeEmailDomain();
    }

    public function testBypass(): void
    {
        $request = Request::create('/');
        $request->attributes->set(AccessKeyListener::CAPABILITIES, [AccessKeyCapability::RateLimitBypass->value]);

        self::assertSame([3, 3], self::countAccepted($request));
    }
}
