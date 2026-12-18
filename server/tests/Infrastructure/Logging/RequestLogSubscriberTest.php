<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Logging;

use Monolog\Level;
use Monolog\Logger;
use RuntimeException;
use Monolog\LogRecord;
use App\Tests\TestHelperTrait;
use Monolog\Handler\TestHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use App\Infrastructure\Logging\RequestLogSubscriber;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use App\Infrastructure\Logging\ContextSanitizerProcessor;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of RequestLogSubscriber and of the processors adding the request identifier and the credential,
 *  through the API with a handler collecting the records.
 */
final class RequestLogSubscriberTest extends WebTestCase
{
    use TestHelperTrait;

    private KernelBrowser $client;
    private TestHandler $handler;

    protected function setUp(): void
    {
        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());

        $this->handler = new TestHandler();

        /** @var Logger $logger */
        $logger = $this->client->getContainer()->get('logger');
        $logger->pushHandler($this->handler);
    }

    /**
     * Records of the request written by the subscriber, whose message starts with the given text.
     *
     * @return LogRecord[]
     */
    private function findRecords(string $start): array
    {
        return array_values(array_filter(
            $this->handler->getRecords(),
            static fn (LogRecord $record): bool => str_starts_with($record->message, $start)
        ));
    }

    public function testLogRequest(): void
    {
        $this->client->request('GET', '/v1/link/test1?debug=1', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY,
            'HTTP_USER_AGENT' => 'PHPUnit'
        ]);

        $requestId = $this->client->getResponse()->headers->get('X-RVN-Request-Id');
        $request = $this->findRecords('→')[0];
        $summary = $this->findRecords('{method} {path} {status}')[0];
        $response = $this->findRecords('←')[0];

        self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', (string) $requestId);
        self::assertSame('***', $request->context['headers']['authorization']);
        self::assertSame('PHPUnit', $request->context['user_agent']);
        self::assertSame(Level::Info, $summary->level);
        self::assertSame(['debug' => '1'], $summary->context['query']);
        self::assertSame('127.0.0.0', $summary->context['ip']);
        self::assertIsFloat($summary->context['duration_ms']);
        self::assertSame($requestId, $summary->extra['request_id']);
        self::assertSame('admin', $summary->extra['credential']);
        self::assertStringContainsString('"slug":"test1"', $response->context['body']);
    }

    public function testLogException(): void
    {
        $this->client->request('GET', '/v1/link/missing-link');

        $body = $this->client->getResponse()->getContent();
        $exception = $this->findRecords('✗')[0];
        $summary = $this->findRecords('{method} {path} {status}')[0];

        self::assertSame(Level::Warning, $exception->level);
        self::assertSame(Level::Warning, $summary->level);
        self::assertSame(404, $summary->context['status']);
        self::assertStringContainsString((string) $exception->extra['request_id'], (string) $body);
    }

    public function testSkipHealthCheck(): void
    {
        $this->client->request('GET', '/');

        self::assertTrue($this->client->getResponse()->headers->has('X-RVN-Request-Id'));
        self::assertSame([], $this->findRecords('{method} {path} {status}'));
        self::assertSame([], $this->findRecords('→'));
    }

    public function testEventsOutsideRequestLog(): void
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $subscriber = new RequestLogSubscriber(
            new Logger('app', [$this->handler], [new ContextSanitizerProcessor()])
        );
        $subRequest = new RequestEvent($kernel, new Request(), HttpKernelInterface::SUB_REQUEST);
        $exception = new RuntimeException('Failed for jane@domain.com');
        $request = Request::create('/v1/link/test1');
        $request->server->remove('REMOTE_ADDR');

        $subscriber->onRequest($subRequest);
        $subscriber->onException(new ExceptionEvent($kernel, $request, HttpKernelInterface::SUB_REQUEST, $exception));
        $subscriber->onException(new ExceptionEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $exception));

        $record = $this->handler->getRecords()[0];

        self::assertFalse($subRequest->getRequest()->attributes->has('_request_id'));
        self::assertCount(1, $this->handler->getRecords());
        self::assertSame(Level::Error, $record->level);
        self::assertSame('Failed for j***@domain.com', $record->context['message']);
        self::assertNull($record->context['duration_ms']);
        self::assertNull($record->context['ip']);
        self::assertSame([
            KernelEvents::REQUEST => ['onRequest', 4096],
            KernelEvents::EXCEPTION => ['onException', 64],
            KernelEvents::RESPONSE => ['onResponse', -1024],
            KernelEvents::TERMINATE => ['onTerminate', 1024]
        ], RequestLogSubscriber::getSubscribedEvents());
    }
}
