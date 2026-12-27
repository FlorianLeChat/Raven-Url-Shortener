<?php

declare(strict_types=1);

namespace App\Tests\Responder;

use RuntimeException;
use PHPUnit\Framework\TestCase;
use App\Responder\ErrorResponder;
use App\Domain\Shared\ValidationFailed;
use App\Responder\DomainExceptionMapper;
use App\Domain\Link\Exception\PasswordRequired;
use Symfony\Component\Translation\IdentityTranslator;
use App\Domain\Link\Exception\TooManyPasswordAttempts;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Tests of ErrorResponder.
 */
final class ErrorResponderTest extends TestCase
{
    private ErrorResponder $responder;

    protected function setUp(): void
    {
        $this->responder = new ErrorResponder(new IdentityTranslator(), new DomainExceptionMapper());
    }

    public function testHttpException(): void
    {
        $response = $this->responder->respond(new TooManyRequestsHttpException(30, 'Too many requests'), null);

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('30', $response->headers->get('Retry-After'));
        self::assertSame('application/json', $response->headers->get('Content-Type'));
    }

    public function testDomainExceptionHeaders(): void
    {
        $limited = $this->responder->respond(new TooManyPasswordAttempts(30), null);
        $unauthorized = $this->responder->respond(new PasswordRequired(), null);

        self::assertSame(429, $limited->getStatusCode());
        self::assertSame('30', $limited->headers->get('Retry-After'));
        self::assertSame(401, $unauthorized->getStatusCode());
        self::assertSame('Password', $unauthorized->headers->get('WWW-Authenticate'));
        self::assertSame('{"code":401,"message":"password.missing","requestId":null}', $unauthorized->getContent());
    }

    public function testInvalidUtf8(): void
    {
        $refusal = ValidationFailed::single('slug', 'REGEX_FAILED_ERROR', "a\xFF", 'Not valid.');
        $response = $this->responder->respond($refusal, null);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString('"value":"a\ufffd"', (string) $response->getContent());
    }

    public function testResponseIsNotSharedBetweenRequests(): void
    {
        $firstResponse = $this->responder->respond(new TooManyRequestsHttpException(30, 'Too many'), null);
        $secondResponse = $this->responder->respond(new RuntimeException('Internal error'), null);

        self::assertNotSame($firstResponse, $secondResponse);
        self::assertSame(500, $secondResponse->getStatusCode());
        self::assertFalse($secondResponse->headers->has('Retry-After'));
        self::assertSame('{"code":500,"message":"internal_server_error","requestId":null}', $secondResponse->getContent());
    }
}
