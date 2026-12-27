<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use Monolog\Logger;
use Psr\Log\NullLogger;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;
use Monolog\Handler\TestHandler;
use App\Infrastructure\Http\OriginListener;
use Monolog\Processor\PsrLogMessageProcessor;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Logging\LoggedRequest;
use App\Infrastructure\Logging\ContextSanitizerProcessor;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Tests of OriginListener, for a public and a private API.
 */
final class OriginListenerTest extends TestCase
{
    private const string API_KEY = 'private-api-key';

    private const string ALLOWED_ORIGIN = 'https://url.domain.com';

    private const string PUBLIC_IP = '203.0.113.5';

    private const string PRIVATE_IP = '172.16.0.1';

    /**
     * Creates the listener with a translator answering the translation keys.
     *
     * @param string[] $allowedOrigins
     */
    private function createListener(
        bool $isPrivateApi,
        array $allowedOrigins = [self::ALLOWED_ORIGIN],
        LoggerInterface $logger = new NullLogger(),
        string $apiKey = self::API_KEY
    ): OriginListener {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $settings = new InMemoryInstanceSettingsRepository();
        $settings->settings->privateApi->enabled = $isPrivateApi;
        $settings->settings->privateApi->allowedOrigins = $allowedOrigins;
        $settings->settings->privateApi->key = $apiKey === '' ? null : $apiKey;

        return new OriginListener($logger, $translator, $settings);
    }

    /**
     * Runs the listener as the kernel does: on the request, then on the response of the action.
     * A refused request throws before the action, which never runs.
     *
     * @param array<string, string> $headers
     * @param array<string, mixed> $attributes Attributes set by the router and by AdminApiKeyListener.
     */
    private function dispatch(
        OriginListener $listener,
        array $headers = [],
        string $method = 'GET',
        string $ipAddress = self::PUBLIC_IP,
        array $attributes = []
    ): Response {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $request = Request::create('/v1/link', $method, server: ['REMOTE_ADDR' => $ipAddress]);
        $request->headers->add($headers);
        $request->attributes->add($attributes);

        $listener->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));

        $event = new ResponseEvent(
            $kernel,
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response(status: Response::HTTP_NO_CONTENT)
        );

        $listener->onKernelResponse($event);

        return $event->getResponse();
    }

    public function testPublicApiWithoutOrigin(): void
    {
        $response = $this->dispatch($this->createListener(false));

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function testPublicApiWithUnexpectedAuthorization(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('unexpected_authorization');

        $this->dispatch($this->createListener(false), ['Authorization' => 'Bearer link-key']);
    }

    public function testPublicApiWithUnknownApiKey(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('invalid_api_key');

        $this->dispatch($this->createListener(false), ['X-RVN-Api-Key' => self::API_KEY]);
    }

    public function testPublicApiAllowsEveryOrigin(): void
    {
        $response = $this->dispatch($this->createListener(false), ['Origin' => 'https://other.com']);

        self::assertSame('*', $response->headers->get('Access-Control-Allow-Origin'));
        self::assertSame(
            'Content-Type, Authorization, X-RVN-Api-Key, MCP-Protocol-Version, Mcp-Method, Mcp-Name',
            $response->headers->get('Access-Control-Allow-Headers')
        );
        self::assertSame('X-RVN-Api-Key-Rotation-Deadline', $response->headers->get('Access-Control-Expose-Headers'));
        self::assertSame('3600', $response->headers->get('Access-Control-Max-Age'));
    }

    public function testPreflightRequest(): void
    {
        $response = $this->dispatch($this->createListener(true), ['Origin' => self::ALLOWED_ORIGIN], 'OPTIONS');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(self::ALLOWED_ORIGIN, $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function testPrivateApiWithAllowedOriginAndValidApiKey(): void
    {
        $response = $this->dispatch($this->createListener(true), [
            'Origin' => self::ALLOWED_ORIGIN,
            'X-RVN-Api-Key' => self::API_KEY
        ]);

        $adminResponse = $this->dispatch(
            $this->createListener(true),
            ['Origin' => self::ALLOWED_ORIGIN, 'Authorization' => 'Bearer admin-api-key'],
            attributes: [AdminApiKeyListener::IS_ADMIN => true]
        );

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertSame(Response::HTTP_NO_CONTENT, $adminResponse->getStatusCode());
        self::assertSame(self::ALLOWED_ORIGIN, $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function testPrivateApiWithoutConfiguredApiKey(): void
    {
        $listener = $this->createListener(true, apiKey: '');
        $response = $this->dispatch($listener, ['Origin' => self::ALLOWED_ORIGIN]);

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('invalid_api_key');

        $this->dispatch($listener, ['Origin' => self::ALLOWED_ORIGIN, 'X-RVN-Api-Key' => self::API_KEY]);
    }

    public function testPrivateApiOnLinkCredentialsRoute(): void
    {
        $response = $this->dispatch(
            $this->createListener(true),
            ['Origin' => self::ALLOWED_ORIGIN, 'X-RVN-Api-Key' => self::API_KEY, 'Authorization' => 'Bearer link-key'],
            'PATCH',
            attributes: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY]
        );

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('invalid_api_key');

        $this->dispatch(
            $this->createListener(true),
            ['Origin' => self::ALLOWED_ORIGIN, 'Authorization' => 'Password link-password'],
            attributes: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_PASSWORD]
        );
    }

    public function testPrivateApiWithAccessKey(): void
    {
        $keyOrigin = 'https://partner.com';
        $privateAccess = [
            AccessKeyListener::CAPABILITIES => [AccessKeyCapability::PrivateApi->value],
            AccessKeyListener::ALLOWED_ORIGINS => [$keyOrigin]
        ];

        $scriptResponse = $this->dispatch(
            $this->createListener(true),
            ['X-RVN-Api-Key' => 'access-key'],
            attributes: $privateAccess
        );
        $browserResponse = $this->dispatch(
            $this->createListener(true),
            ['Origin' => $keyOrigin, 'X-RVN-Api-Key' => 'access-key'],
            attributes: $privateAccess
        );
        $preflightResponse = $this->dispatch(
            $this->createListener(true),
            ['Origin' => $keyOrigin],
            'OPTIONS',
            attributes: [AccessKeyListener::ALLOWED_ORIGINS => [$keyOrigin]]
        );

        self::assertSame(Response::HTTP_NO_CONTENT, $scriptResponse->getStatusCode());
        self::assertSame($keyOrigin, $browserResponse->headers->get('Access-Control-Allow-Origin'));
        self::assertSame(['Origin'], $browserResponse->getVary());
        self::assertSame($keyOrigin, $preflightResponse->headers->get('Access-Control-Allow-Origin'));

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('invalid_api_key');

        $this->dispatch(
            $this->createListener(true),
            ['Origin' => self::ALLOWED_ORIGIN, 'X-RVN-Api-Key' => 'access-key'],
            attributes: [AccessKeyListener::CAPABILITIES => [AccessKeyCapability::TrustedLinks->value]]
        );
    }

    public function testPrivateApiWithAccessKeyFromUndeclaredOrigin(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('invalid_origin');

        $this->dispatch(
            $this->createListener(true),
            ['Origin' => 'https://other.com', 'X-RVN-Api-Key' => 'access-key'],
            attributes: [AccessKeyListener::CAPABILITIES => [AccessKeyCapability::PrivateApi->value]]
        );
    }

    public function testPrivateApiWithWildcardOrigin(): void
    {
        $response = $this->dispatch($this->createListener(true, ['*']), [
            'Origin' => 'https://other.com',
            'X-RVN-Api-Key' => self::API_KEY
        ]);

        self::assertSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function testPrivateApiWithoutAllowedOrigins(): void
    {
        $response = $this->dispatch($this->createListener(true, []), [
            'Origin' => 'https://other.com',
            'X-RVN-Api-Key' => self::API_KEY
        ], ipAddress: self::PRIVATE_IP);

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function testPrivateApiWithUnauthorizedOrigin(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('invalid_origin');

        $this->dispatch($this->createListener(true), [
            'Origin' => 'https://other.com',
            'X-RVN-Api-Key' => self::API_KEY
        ]);
    }

    public function testPrivateApiFromLocalNetworkWithoutApiKey(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('invalid_api_key');

        $this->dispatch($this->createListener(true), ['Origin' => 'https://other.com'], ipAddress: self::PRIVATE_IP);
    }

    /**
     * Refused API keys, with the message each one leaves in the logs.
     *
     * @return iterable<string, array{array<string, string>, string}>
     *
     * @author Claude
     */
    public static function provideRefusedApiKeys(): iterable
    {
        yield 'invalid key' => [['X-RVN-Api-Key' => 'wrong-key'], 'HTTP request with an invalid API key'];
        yield 'missing key' => [[], 'HTTP request with no API key'];
    }

    /**
     * Goes through the processors of the application, which mask the secrets before they build the message.
     *
     * @param array<string, string> $headers
     *
     * @author Claude
     */
    #[DataProvider('provideRefusedApiKeys')]
    public function testPrivateApiLogsRefusedApiKey(array $headers, string $expectedMessage): void
    {
        $handler = new TestHandler();
        $sanitizer = new ContextSanitizerProcessor(new LoggedRequest());
        $logger = new Logger('app', [$handler], [$sanitizer, new PsrLogMessageProcessor()]);
        $listener = $this->createListener(true, logger: $logger);

        try {
            $this->dispatch($listener, ['Origin' => self::ALLOWED_ORIGIN] + $headers);
            self::fail('The request must be refused.');
        } catch (AccessDeniedHttpException $exception) {
            self::assertSame('invalid_api_key', $exception->getMessage());
        }

        $records = $handler->getRecords();

        self::assertCount(1, $records);
        self::assertSame($expectedMessage, $records[0]->message);
        self::assertStringNotContainsString('wrong-key', (string) json_encode($records[0]->context));
    }
}
