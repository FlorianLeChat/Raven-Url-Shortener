<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\EventListener;

use Monolog\Level;
use Monolog\Logger;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use Monolog\Handler\TestHandler;
use App\Tests\Mock\UnreachableCachePool;
use App\Domain\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\EventListener\LimiterListener;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use App\Infrastructure\EventListener\AccessKeyListener;
use App\Infrastructure\EventListener\AdminApiKeyListener;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Tests of LimiterListener, with in-memory limiters allowing a single request.
 */
final class LimiterListenerTest extends TestCase
{
    private const string CLIENT_IP = '203.0.113.5';

    /**
     * Creates a fixed window limiter of one minute, stored in memory unless another storage is given.
     */
    private function createLimiter(string $id, ?StorageInterface $storage = null): RateLimiterFactory
    {
        return new RateLimiterFactory([
            'id' => $id,
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute'
        ], $storage ?? new InMemoryStorage());
    }

    /**
     * Creates the listener with a translator answering the translation keys.
     */
    private function createListener(bool $isEnabled, ?StorageInterface $storage = null): LimiterListener
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new LimiterListener(
            $isEnabled,
            ['en', 'fr'],
            new NullLogger(),
            $this->createLimiter('read', $storage),
            $this->createLimiter('write', $storage),
            $translator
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
