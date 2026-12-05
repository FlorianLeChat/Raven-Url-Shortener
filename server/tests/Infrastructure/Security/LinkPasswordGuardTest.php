<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use App\Domain\Entity\Link;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Security\LinkPasswordGuard;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Tests of LinkPasswordGuard, with a limit of 2 wrong passwords per link to reach it quickly.
 */
final class LinkPasswordGuardTest extends TestCase
{
    /**
     * Sends a password to the link from the address.
     */
    private static function attempt(LinkPasswordGuard $guard, Link $link, string $address, string $password): void
    {
        $guard->verify(Request::create('/', server: ['REMOTE_ADDR' => $address]), $link, $password);
    }

    public function testLinkLimitAcrossClients(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $policy = ['policy' => 'sliding_window', 'interval' => '15 minutes'];
        $guard = new LinkPasswordGuard(
            new RateLimiterFactory(['id' => 'client', 'limit' => 10] + $policy, new InMemoryStorage()),
            new RateLimiterFactory(['id' => 'link', 'limit' => 2] + $policy, new InMemoryStorage()),
            $translator
        );

        $link = new Link();
        $link->password = password_hash('password123', PASSWORD_BCRYPT, ['cost' => 4]);

        foreach (['203.0.113.1', '203.0.113.2'] as $address) {
            try {
                self::attempt($guard, $link, $address, 'wrong');
            } catch (AccessDeniedHttpException) {
            }
        }

        $this->expectException(TooManyRequestsHttpException::class);
        $this->expectExceptionMessage('password.too_many_attempts');

        self::attempt($guard, $link, '203.0.113.3', 'password123');
    }
}
