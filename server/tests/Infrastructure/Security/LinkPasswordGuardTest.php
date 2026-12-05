<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Infrastructure\Security\LinkPasswordGuard;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Domain\Link\Exception\TooManyPasswordAttempts;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of LinkPasswordGuard, with a limit of 2 wrong passwords per link to reach it quickly.
 */
final class LinkPasswordGuardTest extends TestCase
{
    public function testLinkLimitAcrossClients(): void
    {
        $policy = ['policy' => 'sliding_window', 'interval' => '15 minutes'];
        $requestStack = new RequestStack();
        $guard = new LinkPasswordGuard(
            new RateLimiterFactory(['id' => 'client', 'limit' => 10] + $policy, new InMemoryStorage()),
            new RateLimiterFactory(['id' => 'link', 'limit' => 2] + $policy, new InMemoryStorage()),
            $requestStack
        );

        $link = new Link();

        foreach (['203.0.113.1', '203.0.113.2'] as $address) {
            $requestStack->push(Request::create('/', server: ['REMOTE_ADDR' => $address]));
            $guard->check($link);
            $guard->recordFailure($link);
            $requestStack->pop();
        }

        $this->expectException(TooManyPasswordAttempts::class);
        $this->expectExceptionMessage('password.too_many_attempts');

        $requestStack->push(Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.3']));
        $guard->check($link);
    }
}
