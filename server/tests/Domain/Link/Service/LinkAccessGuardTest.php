<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use PHPUnit\Framework\TestCase;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Entity\Link;
use App\Tests\Mock\ApiKeyAuditSpy;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Exception\LinkDisabled;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Service\LinkAccessGuard;
use App\Domain\Link\Exception\ApiKeyRequired;

/**
 * Tests of LinkAccessGuard, with a link whose API key is known.
 */
final class LinkAccessGuardTest extends TestCase
{
    private const string API_KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa=';

    private ApiKeyAuditSpy $audit;

    private LinkAccessGuard $guard;

    private Link $link;

    protected function setUp(): void
    {
        $this->audit = new ApiKeyAuditSpy();
        $this->guard = new LinkAccessGuard($this->audit);

        $this->link = new Link();
        $this->link->apiKey = new LinkApiKey();
        $this->link->apiKey->key = SecretKey::hash(self::API_KEY);
        $this->link->apiKey->expiresAt = new DateTimeImmutable('+1 month');
    }

    public function testAdministratorSkipsTheApiKey(): void
    {
        $this->guard->checkManagement(new Caller(true), $this->link);

        self::assertSame([], $this->audit->outcomes);
    }

    public function testMissingApiKey(): void
    {
        try {
            $this->guard->checkManagement(new Caller(), $this->link);
            self::fail('A caller without a key manages the link.');
        } catch (ApiKeyRequired) {
            self::assertSame([false], $this->audit->outcomes);
        }
    }

    public function testWrongApiKey(): void
    {
        try {
            $this->guard->checkManagement(new Caller(authorization: 'Basic ' . self::API_KEY), $this->link);
            self::fail('A key sent under another scheme manages the link.');
        } catch (InvalidApiKey) {
            self::assertSame([false], $this->audit->outcomes);
        }

        $this->expectException(InvalidApiKey::class);

        $this->guard->checkManagement(new Caller(authorization: 'Bearer ' . str_repeat('b', 43) . '='), $this->link);
    }

    public function testLockedLink(): void
    {
        $caller = new Caller(authorization: 'Bearer ' . self::API_KEY);

        $this->guard->checkManagement($caller, $this->link);
        $this->link->reported = true;

        try {
            $this->guard->checkManagement($caller, $this->link);
            self::fail('A reported link is managed.');
        } catch (LinkReported) {
            $this->link->enabled = false;
        }

        $this->expectException(LinkDisabled::class);

        $this->guard->checkManagement($caller, $this->link);
    }

    public function testExpiredApiKey(): void
    {
        $caller = new Caller(authorization: 'Bearer ' . self::API_KEY);
        $this->link->apiKey->expiresAt = new DateTimeImmutable('-10 days');

        $this->guard->checkRotation($caller, $this->link);

        try {
            $this->guard->checkOwnership($caller, $this->link);
            self::fail('An expired key reads the link.');
        } catch (ApiKeyExpired $exception) {
            self::assertEquals($this->link->apiKey->getRotationDeadline(), $exception->rotationDeadline);
        }

        $this->link->apiKey->expiresAt = new DateTimeImmutable('-31 days');

        try {
            $this->guard->checkRotation($caller, $this->link);
            self::fail('A key past its grace period is rotated.');
        } catch (ApiKeyExpired $exception) {
            self::assertNull($exception->rotationDeadline);
            self::assertSame([true, true, true], $this->audit->outcomes);
        }
    }
}
