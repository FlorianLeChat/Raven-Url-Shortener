<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Logging;

use Monolog\Level;
use LogicException;
use RuntimeException;
use DateTimeImmutable;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use App\Domain\Instance\Enum\LogMasking;
use App\Infrastructure\Logging\Credential;
use App\Infrastructure\Logging\LogPrivacy;
use App\Infrastructure\Logging\LoggedRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelEvents;
use App\Infrastructure\Logging\LogLineFormatter;
use App\Infrastructure\Logging\RequestIdProcessor;
use App\Infrastructure\Logging\CredentialProcessor;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use App\Infrastructure\Logging\ContextSanitizerProcessor;

/**
 * Tests of the log processors outside a request: in a console command, before any credential is checked, and the
 *  sanitizing of the context.
 */
final class LogProcessorTest extends TestCase
{
    /**
     * Creates an empty record.
     */
    private static function createRecord(): LogRecord
    {
        return new LogRecord(new DateTimeImmutable(), 'app', Level::Info, 'Message');
    }

    public function testRequestIdInConsole(): void
    {
        $processor = new RequestIdProcessor(new LoggedRequest());

        self::assertSame([], $processor(self::createRecord())->extra);

        $processor->startRun();
        $runId = $processor(self::createRecord())->extra['run_id'] ?? '';

        $processor->endRun();

        self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $runId);
        self::assertSame([], $processor(self::createRecord())->extra);
    }

    public function testCredential(): void
    {
        $loggedRequest = new LoggedRequest();
        $processor = new CredentialProcessor($loggedRequest);
        $request = Request::create('/v1/link/test1');

        self::assertSame([], $processor(self::createRecord())->extra);

        $loggedRequest->start(new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST
        ));

        self::assertSame([], $processor(self::createRecord())->extra);

        Credential::record($request, Credential::ACCESS_KEY, true, 'key-id');

        self::assertSame(
            ['credential' => 'access_key', 'credential_status' => 'accepted', 'access_key' => 'key-id'],
            $processor(self::createRecord())->extra
        );
        self::assertSame(
            [KernelEvents::REQUEST => ['start', 8192], KernelEvents::TERMINATE => ['reset', -8192]],
            LoggedRequest::getSubscribedEvents()
        );
    }

    public function testExceptionOnALine(): void
    {
        $loggedRequest = new LoggedRequest();
        $formatter = new LogLineFormatter($loggedRequest, '%message% - %context%', 'Y-m-d');
        $refusal = new RuntimeException('550 <jane@domain.com> unknown', 550);
        $exception = new LogicException('Not sent to jane@domain.com', previous: $refusal);
        $format = static fn (): string => $formatter->format(self::createRecord()->with(context: [
            'exception' => $exception
        ]));

        $line = $format();

        self::assertStringNotContainsString('jane', $line);
        self::assertStringContainsString('[object] (LogicException(code: 0): Not sent to j***@domain.com at ', $line);
        self::assertStringContainsString('LogProcessorTest.php:' . $exception->getLine() . ')', $line);
        self::assertStringContainsString("\n[previous exception] [object] (RuntimeException(code: 550): 550 <j***@", $line);

        $settings = new InMemoryInstanceSettingsRepository();
        $settings->settings->website->privacy->logMasking = LogMasking::None;
        $request = Request::create('/');
        new LogPrivacy($settings)->read($request);
        $loggedRequest->start(new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST
        ));

        self::assertStringContainsString('Not sent to jane@domain.com at ', $format());
    }

    public function testContextSanitizer(): void
    {
        $exception = new RuntimeException('Failed');
        $record = self::createRecord()->with(context: [
            'email' => 'jane@domain.com',
            'token' => 'secret',
            'url' => 'https://hooks.example.com/T0/secret',
            'exception' => $exception
        ]);

        self::assertSame([
            'email' => 'j***@domain.com',
            'token' => '***',
            'url' => 'https://hooks.example.com/***',
            'exception' => $exception
        ], new ContextSanitizerProcessor(new LoggedRequest())($record)->context);
    }
}
