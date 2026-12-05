<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use Monolog\Level;
use Monolog\Logger;
use RuntimeException;
use PHPUnit\Framework\TestCase;
use Monolog\Handler\TestHandler;
use App\Responder\ErrorResponder;
use App\Responder\DomainExceptionMapper;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\ExceptionListener;
use App\Domain\Link\Exception\PasswordRequired;
use App\Infrastructure\Logging\RequestIdentifier;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/**
 * Tests of ExceptionListener.
 */
final class ExceptionListenerTest extends TestCase
{
    public function testOnlyServerErrorsAreLoggedAsCritical(): void
    {
        $handler = new TestHandler();
        $listener = new ExceptionListener(
            new ErrorResponder(new IdentityTranslator(), new DomainExceptionMapper()),
            new Logger('app', [$handler])
        );
        $kernel = $this->createStub(HttpKernelInterface::class);
        $request = new Request();
        $request->attributes->set(RequestIdentifier::ATTRIBUTE, 'abc123');
        $type = HttpKernelInterface::MAIN_REQUEST;

        $domainEvent = new ExceptionEvent($kernel, $request, $type, new PasswordRequired());
        $listener($domainEvent);

        self::assertFalse($handler->hasRecords(Level::Critical));

        $serverEvent = new ExceptionEvent($kernel, $request, $type, new RuntimeException('Boom'));
        $listener($serverEvent);

        self::assertTrue($handler->hasCriticalThatContains('Boom'));
        self::assertSame(
            '{"code":500,"message":"internal_server_error","requestId":"abc123"}',
            $serverEvent->getResponse()?->getContent()
        );
    }
}
