<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Domain\Report\Exception\LinkAlreadyReported;
use App\Infrastructure\Security\ClientReportLimiter;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of ClientReportLimiter.
 *
 * @author Claude
 */
final class ClientReportLimiterTest extends TestCase
{
    /**
     * Limiter of the client sending the request.
     *
     * @author Claude
     */
    private static function createLimiter(Request $request): ClientReportLimiter
    {
        $policy = ['id' => 'report', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '30 days'];

        return new ClientReportLimiter(
            new RequestStack([$request]),
            new RateLimiterFactory($policy, new InMemoryStorage()),
            new InMemoryInstanceSettingsRepository()
        );
    }

    public function testOneReportPerLink(): void
    {
        $link = new Link();
        $limiter = self::createLimiter(Request::create('/'));
        $limiter->consume($link);
        $limiter->consume(new Link());

        $this->expectException(LinkAlreadyReported::class);

        $limiter->consume($link);
    }

    public function testOneReportPerBlock(): void
    {
        $link = new Link();
        $request = Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:1::1']);
        $limiter = self::createLimiter($request);
        $limiter->consume($link);
        $request->server->set('REMOTE_ADDR', '2001:db8:2:1::1');
        $limiter->consume($link);
        $request->server->set('REMOTE_ADDR', '2001:db8:1:2::1');

        $this->expectException(LinkAlreadyReported::class);

        $limiter->consume($link);
    }

    public function testBypass(): void
    {
        $link = new Link();
        $request = Request::create('/');
        $request->attributes->set(AccessKeyListener::CAPABILITIES, [AccessKeyCapability::RateLimitBypass->value]);
        $limiter = self::createLimiter($request);

        $this->expectNotToPerformAssertions();

        $limiter->consume($link);
        $limiter->consume($link);
    }
}
