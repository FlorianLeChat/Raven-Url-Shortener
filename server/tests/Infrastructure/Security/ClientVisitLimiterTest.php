<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Infrastructure\Security\ClientVisitLimiter;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of ClientVisitLimiter.
 *
 * @author Claude
 */
final class ClientVisitLimiterTest extends TestCase
{
    /**
     * Limiter of the client sending the request.
     *
     * @author Claude
     */
    private static function createLimiter(Request $request): ClientVisitLimiter
    {
        $policy = ['id' => 'visit', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '30 days'];

        return new ClientVisitLimiter(
            new RequestStack([$request]),
            new RateLimiterFactory($policy, new InMemoryStorage())
        );
    }

    public function testOneVisitPerClient(): void
    {
        $link = new Link();
        $request = Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:1::1']);
        $limiter = self::createLimiter($request);

        self::assertTrue($limiter->recordVisit($link));
        self::assertTrue($limiter->recordVisit(new Link()));
        self::assertFalse($limiter->recordVisit($link));

        $request->server->set('REMOTE_ADDR', '2001:db8:1:2::1');

        self::assertFalse($limiter->recordVisit($link));

        $request->server->set('REMOTE_ADDR', '2001:db8:2:1::1');

        self::assertTrue($limiter->recordVisit($link));
    }

    public function testBypass(): void
    {
        $link = new Link();
        $request = Request::create('/');
        $request->attributes->set(AccessKeyListener::CAPABILITIES, [AccessKeyCapability::RateLimitBypass->value]);
        $limiter = self::createLimiter($request);

        self::assertTrue($limiter->recordVisit($link));
        self::assertTrue($limiter->recordVisit($link));
    }
}
