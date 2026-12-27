<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Exception\TooManyLinks;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\Security\ClientLinkCreationLimiter;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of ClientLinkCreationLimiter, with a limit of 2 links per client to reach it quickly.
 *
 * @author Claude
 */
final class ClientLinkCreationLimiterTest extends TestCase
{
    /**
     * Limiter of the client sending the request.
     *
     * @author Claude
     */
    private static function createLimiter(
        Request $request,
        InMemoryStorage $storage = new InMemoryStorage()
    ): ClientLinkCreationLimiter {
        $policy = ['policy' => 'sliding_window', 'interval' => '1 day'];

        return new ClientLinkCreationLimiter(
            new RequestStack([$request]),
            new RateLimiterFactory(['id' => 'client', 'limit' => 2] + $policy, $storage),
            new RateLimiterFactory(['id' => 'block', 'limit' => 3] + $policy, $storage),
            new RateLimiterFactory(['id' => 'assistant', 'limit' => 1] + $policy, $storage)
        );
    }

    /**
     * Limiter of a client at the address.
     *
     * @author Claude
     */
    private static function createLimiterAt(string $address, InMemoryStorage $storage): ClientLinkCreationLimiter
    {
        return self::createLimiter(Request::create('/', server: ['REMOTE_ADDR' => $address]), $storage);
    }

    public function testLimitPerClient(): void
    {
        $limiter = self::createLimiter(Request::create('/'));
        $limiter->consume();
        $limiter->check();
        $limiter->check();
        $limiter->consume();

        foreach ([$limiter->check(...), $limiter->consume(...)] as $attempt) {
            try {
                $attempt();
                self::fail('A client creates more links than its limit.');
            } catch (TooManyLinks $exception) {
                self::assertGreaterThan(0, $exception->retryAfter);
            }
        }
    }

    public function testLimitPerBlock(): void
    {
        $storage = new InMemoryStorage();
        $first = self::createLimiterAt('2001:db8:1:1::1', $storage);

        for ($link = 0; $link < 4; $link++) {
            try {
                $first->consume();
            } catch (TooManyLinks) {
                self::assertGreaterThanOrEqual(2, $link);
            }
        }

        $second = self::createLimiterAt('2001:db8:1:2::1', $storage);
        $second->check();
        $second->consume();
        self::createLimiterAt('2001:db8:2:1::1', $storage)->consume();

        foreach ([$second->check(...), $second->consume(...)] as $attempt) {
            try {
                $attempt();
                self::fail('A block creates more links than its limit.');
            } catch (TooManyLinks $exception) {
                self::assertGreaterThan(0, $exception->retryAfter);
            }
        }
    }

    /**
     * An assistant creating links without the CAPTCHA shares a lower limit with its block, and leaves the usual one alone
     *  once past it.
     */
    public function testLimitWithoutCaptcha(): void
    {
        $storage = new InMemoryStorage();
        $request = Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:1::1']);
        $request->attributes->set(CaptchaVerifier::IS_EXEMPT, true);
        $limiter = self::createLimiter($request, $storage);
        $limiter->check();
        $limiter->consume();

        try {
            $limiter->consume();
            self::fail('An assistant creates more links than its limit.');
        } catch (TooManyLinks $exception) {
            self::assertSame('1', (string) $exception->toMessage()->parameters['%max%']);
        }

        self::createLimiterAt('2001:db8:1:1::1', $storage)->consume();
    }

    public function testBypass(): void
    {
        $request = Request::create('/');
        $request->attributes->set(AccessKeyListener::CAPABILITIES, [AccessKeyCapability::RateLimitBypass->value]);
        $limiter = self::createLimiter($request);

        $this->expectNotToPerformAssertions();

        for ($link = 0; $link < 3; $link++) {
            $limiter->check();
            $limiter->consume();
        }
    }
}
