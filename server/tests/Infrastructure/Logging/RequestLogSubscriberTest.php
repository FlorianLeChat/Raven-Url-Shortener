<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Logging;

use Monolog\Level;
use Monolog\Logger;
use RuntimeException;
use Monolog\LogRecord;
use App\Tests\TestHelperTrait;
use Monolog\Handler\TestHandler;
use App\Domain\Instance\Enum\LogMasking;
use App\Infrastructure\Logging\LogPrivacy;
use App\Infrastructure\Logging\LoggedRequest;
use Doctrine\DBAL\Exception as DBALException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelEvents;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use App\Infrastructure\Logging\RequestLogSubscriber;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use App\Domain\Instance\Port\InstanceSettingsRepository;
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

    /**
     * The administrator may lift the masking, but never the one of the keys.
     */
    public function testLogRequestUnmasked(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->website->privacy->logMasking = LogMasking::None;
            $settings->website->privacy->align();
        });

        $this->client->request('GET', '/v1/link/test1?email=jane@domain.com&token=abc', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY,
            'HTTP_REFERER' => 'https://example.com/page?id=4'
        ]);

        $request = $this->findRecords('→')[0];
        $summary = $this->findRecords('{method} {path} {status}')[0];

        self::assertSame('127.0.0.1', $summary->context['ip']);
        self::assertSame(['email' => 'jane@domain.com', 'token' => '***'], $summary->context['query']);
        self::assertSame('***', $request->context['headers']['authorization']);
        self::assertSame(['https://example.com/page?id=4'], $request->context['headers']['referer']);
    }

    /**
     * The protective defaults hold while the database cannot be read.
     */
    public function testPrivacyWithoutDatabase(): void
    {
        $repository = $this->createStub(InstanceSettingsRepository::class);
        $repository->method('get')->willThrowException(
            new class ('Connection refused') extends RuntimeException implements DBALException {
            }
        );
        $request = Request::create('/v1/link/test1');

        new LogPrivacy($repository)->read($request);

        self::assertSame(LogMasking::Full, LogPrivacy::fromRequest($request)->logMasking);
        self::assertSame('127.0.0.0', LogPrivacy::describeAddress($request));
    }

    /**
     * At the `info` level of production, the summary line stands alone and still follows the privacy settings.
     */
    public function testLogRequestAtInfoLevel(): void
    {
        $handler = new TestHandler(Level::Info);
        $repository = new InMemoryInstanceSettingsRepository();
        $repository->settings->website->privacy->fullIpAddresses = true;
        $subscriber = new RequestLogSubscriber(new Logger('app', [$handler]), new LogPrivacy($repository));
        $kernel = $this->createStub(HttpKernelInterface::class);
        $request = Request::create('/v1/link/test1');

        $subscriber->onRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $subscriber->onTerminate(new TerminateEvent($kernel, $request, new Response()));

        $records = $handler->getRecords();

        self::assertCount(1, $records);
        self::assertSame(Level::Info, $records[0]->level);
        self::assertSame('127.0.0.1', $records[0]->context['ip']);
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

    /**
     * The MCP server answers 200 to a refused tool: the summary line gives its name and its status, and the exception its
     *  reason.
     */
    public function testLogToolCall(): void
    {
        $this->client->disableReboot();

        foreach (['get_link' => 404, 'search_links' => 403, 'check_slug' => 400] as $tool => $status) {
            $this->handler->clear();
            $this->client->request('POST', '/v1/mcp', server: self::JSON_HEADERS, content: (string) json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => ['name' => $tool, 'arguments' => ['identifier' => 'missing-link']]
            ]));

            $summary = $this->findRecords('{method} {path} {status}, {tool} {tool_status}')[0];

            self::assertSame(Level::Warning, $summary->level);
            self::assertSame(200, $summary->context['status']);
            self::assertSame($tool, $summary->context['tool']);
            self::assertSame($status, $summary->context['tool_status']);
            self::assertCount($tool === 'get_link' ? 1 : 0, $this->findRecords('✗'));
        }
    }

    public function testSkipHealthCheck(): void
    {
        $this->client->request('GET', '/');

        self::assertTrue($this->client->getResponse()->headers->has('X-RVN-Request-Id'));
        self::assertSame([], $this->findRecords('{method} {path} {status}'));
        self::assertSame([], $this->findRecords('→'));
    }

    /**
     * An exception raised by a CORS preflight request, left out of the logs, writes no line either.
     *
     * @author Claude
     */
    public function testSkipExceptionOfPreflight(): void
    {
        $handler = new TestHandler();
        $privacy = new LogPrivacy(new InMemoryInstanceSettingsRepository());
        $kernel = $this->createStub(HttpKernelInterface::class);
        $request = Request::create('/v1/link/test1', 'OPTIONS');
        $exception = new RuntimeException('Failed');

        new RequestLogSubscriber(new Logger('app', [$handler]), $privacy)->onException(
            new ExceptionEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $exception)
        );

        self::assertSame([], $handler->getRecords());
    }

    public function testEventsOutsideRequestLog(): void
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $subscriber = new RequestLogSubscriber(
            new Logger('app', [$this->handler], [new ContextSanitizerProcessor(new LoggedRequest())]),
            new LogPrivacy(new InMemoryInstanceSettingsRepository())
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
        self::assertCount(2, $this->handler->getRecords());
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
