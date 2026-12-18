<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use Monolog\Level;
use Monolog\Logger;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use Monolog\Handler\TestHandler;
use Symfony\Component\Lock\LockFactory;
use App\Tests\Mock\UnreachableCachePool;
use App\Infrastructure\Security\RateLimit;
use App\Infrastructure\Http\LimiterListener;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use Symfony\Component\Lock\Store\InMemoryStore;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use App\Infrastructure\Security\SettingsRateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Tests of LimiterListener and SettingsRateLimiterFactory, with in-memory limiters whose settings allow a single
 *  request.
 */
final class LimiterListenerTest extends TestCase
{
    private const string CLIENT_IP = '203.0.113.5';

    /**
     * Creates the limiter of the kind, reading its limit from the settings, stored in memory unless another storage
     *  is given.
     */
    private function createLimiter(
        RateLimit $rateLimit,
        InMemoryInstanceSettingsRepository $settings,
        ?StorageInterface $storage
    ): SettingsRateLimiterFactory {
        $lockFactory = new LockFactory(new InMemoryStore());

        return new SettingsRateLimiterFactory($rateLimit, $settings, $storage ?? new InMemoryStorage(), $lockFactory);
    }

    /**
     * Creates the listener with a translator answering the translation keys, and limits of a single request.
     */
    private function createListener(bool $isEnabled, ?StorageInterface $storage = null): LimiterListener
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $settings = new InMemoryInstanceSettingsRepository();
        $settings->settings->rateLimits->enabled = $isEnabled;
        $settings->settings->rateLimits->readApi = 1;
        $settings->settings->rateLimits->writeApi = 1;

        return new LimiterListener(
            ['en', 'fr'],
            new NullLogger(),
            $this->createLimiter(RateLimit::ReadApi, $settings, $storage),
            $this->createLimiter(RateLimit::WriteApi, $settings, $storage),
            $translator,
            $settings
        );
    }

    /**
     * Runs the listener on a request from the public IP address `$clientIp`, marked by AdminApiKeyListener
     *  when `$isAdmin` and by AccessKeyListener with the `$capabilities` of an access key.
     *
     * @param list<string> $capabilities
     */
    private function dispatch(
        LimiterListener $listener,
        string $method,
        bool $isAdmin = false,
        array $capabilities = [],
        string $clientIp = self::CLIENT_IP
    ): void {
        $request = Request::create('/v1/link', $method, server: ['REMOTE_ADDR' => $clientIp]);
        $request->attributes->set(AdminApiKeyListener::IS_ADMIN, $isAdmin);
        $request->attributes->set(AccessKeyListener::CAPABILITIES, $capabilities);

        $listener(new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST
        ));
    }

    public function testDisabledLimiter(): void
    {
        $listener = $this->createListener(false);

        $this->dispatch($listener, 'GET');
        $this->dispatch($listener, 'GET');

        $this->expectNotToPerformAssertions();
    }

    public function testReadAndWriteLimitersAreSeparate(): void
    {
        $listener = $this->createListener(true);

        $this->dispatch($listener, 'GET', true);
        $this->dispatch($listener, 'GET');
        $this->dispatch($listener, 'GET', true);
        $this->dispatch($listener, 'GET', capabilities: [AccessKeyCapability::RateLimitBypass->value]);
        $this->dispatch($listener, 'POST');

        $this->expectNotToPerformAssertions();
    }

    public function testUnreachableStorage(): void
    {
        $handler = new TestHandler();
        $pool = new UnreachableCachePool();
        $pool->setLogger(new Logger('cache', [$handler]));
        $listener = $this->createListener(true, new CacheStorage($pool));

        $this->dispatch($listener, 'GET');
        $this->dispatch($listener, 'GET');

        self::assertTrue($handler->hasRecordThatContains('Connection refused', Level::Warning));
    }

    public function testClientKey(): void
    {
        $listener = $this->createListener(true);

        $this->dispatch($listener, 'GET', clientIp: '203.0.113.6');
        $this->dispatch($listener, 'GET', clientIp: '203.0.113.7');
        $this->dispatch($listener, 'GET', clientIp: '2001:db8:0:1::1');

        $this->expectException(TooManyRequestsHttpException::class);

        $this->dispatch($listener, 'GET', clientIp: '2001:db8:0:1:ffff::2');
    }

    public function testRateLimitExceeded(): void
    {
        $listener = $this->createListener(true);

        $this->dispatch($listener, 'DELETE');

        try {
            $this->dispatch($listener, 'PATCH');
            self::fail('The rate limit should have been exceeded.');
        } catch (TooManyRequestsHttpException $exception) {
            $headers = $exception->getHeaders();

            self::assertSame('too_many_requests', $exception->getMessage());
            self::assertSame(1, $headers['X-RVN-RateLimit-Limit']);
            self::assertSame(0, $headers['X-RVN-RateLimit-Remaining']);
            self::assertArrayHasKey('X-RVN-RateLimit-Reset', $headers);
            self::assertArrayHasKey('Retry-After', $headers);
        }
    }
}
