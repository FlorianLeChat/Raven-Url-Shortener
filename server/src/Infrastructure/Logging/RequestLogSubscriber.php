<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\Level;
use Monolog\Logger;
use Random\RandomException;
use App\Domain\Shared\DomainException;
use Symfony\Component\Stopwatch\Stopwatch;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Stopwatch\StopwatchEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Logs each request of the API on one summary line, written once the response is sent: method, path, query, status,
 *  `duration_ms` and IP address (see LogPrivacy), at `info` below 400, `warning` for a 4xx status and `error` for a 5xx.
 *  An exception gets its own `✗` line before the JSON error replaces it (see ErrorResponder).
 * The summary line of a request calling a tool of the MCP server also gives the tool and the status the API gave it, which
 *  sets its level (see ToolCall). The exception of a tool gets its `✗` line as well.
 * At the `debug` level, a `→` line describes the request before the action (user agent, sanitized headers and body)
 *  and a `←` line the sanitized response body; both are built only when a handler takes `debug` records.
 * The Docker health check (`GET /`) and the CORS preflight requests (`OPTIONS`) are not logged. Every request still
 *  gets its identifier (see RequestIdentifier), returned in the `X-RVN-Request-Id` header.
 * The timer of the request lives in a request attribute, not in this service, which a FrankenPHP worker keeps
 *  from one request to the next.
 */
final readonly class RequestLogSubscriber implements EventSubscriberInterface
{
    /**
     * Timer of the request, started when the request arrives.
     */
    private const string TIMER = '_request_timer';

    public function __construct(
        #[Autowire(service: 'logger')] private Logger $logger,
        private LogPrivacy $privacy
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 4096],
            KernelEvents::EXCEPTION => ['onException', 64],
            KernelEvents::RESPONSE => ['onResponse', -1024],
            KernelEvents::TERMINATE => ['onTerminate', 1024]
        ];
    }

    /**
     * Tells whether the request is left out of the logs: the health check and the CORS preflight requests.
     */
    private static function isSkipped(Request $request): bool
    {
        $isHealthCheck = $request->getMethod() === 'GET' && $request->getPathInfo() === '/';

        return $isHealthCheck || $request->getMethod() === 'OPTIONS';
    }

    /**
     * Context shared by the lines of a request: what was called and from where (see LogPrivacy).
     *
     * @return array<string, mixed>
     */
    private static function describe(Request $request): array
    {
        return [
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'query' => $request->query->all(),
            'ip' => LogPrivacy::describeAddress($request)
        ];
    }

    /**
     * Body of the request or of its response, masked as the administrator chose.
     *
     * @author Claude
     */
    private static function sanitizeBody(Request $request, string $body): string
    {
        return LogSanitizer::body($body, LogPrivacy::fromRequest($request)->logMasking);
    }

    /**
     * Milliseconds since the start of the request, null when it was never started here.
     */
    private static function getDuration(Request $request): ?float
    {
        $timer = $request->attributes->get(self::TIMER);

        return $timer instanceof StopwatchEvent ? $timer->getDuration() : null;
    }

    /**
     * Level of the summary line, from the status of the response.
     */
    private static function getLevel(int $statusCode): Level
    {
        return match (true) {
            $statusCode >= 500 => Level::Error,
            $statusCode >= 400 => Level::Warning,
            default => Level::Info
        };
    }

    /**
     * Draws the identifier of the request, starts its timer, reads the privacy settings its logs follow and, at the
     *  `debug` level, writes the `→` line.
     * @throws RandomException When the system has no source of randomness.
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest()) {
            return;
        }

        $request->attributes->set(RequestIdentifier::ATTRIBUTE, RequestIdentifier::generate());
        $request->attributes->set(self::TIMER, new Stopwatch(true)->start('request'));

        if (self::isSkipped($request)) {
            return;
        }

        $this->privacy->read($request);

        if (!$this->logger->isHandling(Level::Debug)) {
            return;
        }

        $this->logger->debug('→ {method} {path}', self::describe($request) + [
            'user_agent' => $request->headers->get('User-Agent') ?? '',
            'headers' => $request->headers->all(),
            'body' => self::sanitizeBody($request, $request->getContent())
        ]);
    }

    /**
     * Writes the `✗` line of an exception: `error` for a server error, `warning` for an HTTP error or a refusal
     *  of the domain, never a server error (see DomainExceptionMapper).
     */
    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        $exception = $event->getThrowable();

        if (self::isSkipped($request)) {
            return;
        }

        $isHttpError = $exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500;
        $isClientError = $isHttpError || $exception instanceof DomainException;

        $this->logger->log($isClientError ? Level::Warning : Level::Error, '✗ {method} {path}: {exception}', [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'duration_ms' => self::getDuration($request)
        ] + self::describe($request));
    }

    /**
     * Returns the identifier of the request in the `X-RVN-Request-Id` header, error responses included.
     */
    public function onResponse(ResponseEvent $event): void
    {
        $requestId = RequestIdentifier::fromRequest($event->getRequest());

        if ($event->isMainRequest() && $requestId !== null) {
            $event->getResponse()->headers->set(RequestIdentifier::HEADER, $requestId);
        }
    }

    /**
     * Writes the summary line once the response is sent, then, at the `debug` level, the `←` line.
     */
    public function onTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        if (self::isSkipped($request)) {
            return;
        }

        $statusCode = $response->getStatusCode();

        $toolCall = ToolCall::fromRequest($request);
        $level = self::getLevel(max($statusCode, $toolCall['tool_status'] ?? 0));
        $outcome = $toolCall === null ? '{status}' : '{status}, {tool} {tool_status}';

        $this->logger->log($level, '{method} {path} ' . $outcome . ' ({duration_ms} ms)', [
            'status' => $statusCode,
            'duration_ms' => self::getDuration($request)
        ] + ($toolCall ?? []) + self::describe($request));

        if ($this->logger->isHandling(Level::Debug)) {
            $this->logger->debug('← {method} {path} {status}', [
                'status' => $statusCode,
                'body' => self::readBody($request, $response)
            ] + self::describe($request));
        }
    }

    /**
     * Sanitized body of the response, empty for a streamed or binary one.
     */
    private static function readBody(Request $request, Response $response): string
    {
        $content = $response->getContent();

        return is_string($content) ? self::sanitizeBody($request, $content) : '';
    }
}
