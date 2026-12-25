<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\Report\Exception\TooManyReports;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\Security\ClientDailyReportLimiter;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of ClientDailyReportLimiter, with a limit of 2 reports to reach it quickly.
 *
 * @author Claude
 */
final class ClientDailyReportLimiterTest extends TestCase
{
    /**
     * Limiter of the client sending the request.
     *
     * @author Claude
     */
    private static function createLimiter(Request $request): ClientDailyReportLimiter
    {
        $policy = ['id' => 'reports', 'policy' => 'sliding_window', 'limit' => 2, 'interval' => '1 day'];

        return new ClientDailyReportLimiter(
            new RequestStack([$request]),
            new RateLimiterFactory($policy, new InMemoryStorage())
        );
    }

    public function testLimitPerBlock(): void
    {
        $request = Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:1::1']);
        $limiter = self::createLimiter($request);
        $limiter->consume();
        $limiter->check();
        $limiter->check();
        $request->server->set('REMOTE_ADDR', '2001:db8:1:2::1');
        $limiter->consume();

        foreach ([$limiter->check(...), $limiter->consume(...)] as $attempt) {
            try {
                $attempt();
                self::fail('A client files more reports than its limit.');
            } catch (TooManyReports $exception) {
                self::assertGreaterThan(0, $exception->retryAfter);
            }
        }

        $request->server->set('REMOTE_ADDR', '2001:db8:2:1::1');
        $limiter->check();
    }

    public function testBypass(): void
    {
        $request = Request::create('/');
        $request->attributes->set(AccessKeyListener::CAPABILITIES, [AccessKeyCapability::RateLimitBypass->value]);
        $limiter = self::createLimiter($request);

        $this->expectNotToPerformAssertions();

        for ($report = 0; $report < 3; $report++) {
            $limiter->check();
            $limiter->consume();
        }
    }
}
