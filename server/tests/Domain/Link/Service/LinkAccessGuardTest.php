<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Tests\Mock\ApiKeyAuditSpy;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Port\ThreatChecker;
use App\Domain\Link\Exception\LinkFrozen;
use App\Tests\Mock\InMemoryLinkRepository;
use App\Domain\Link\Exception\LinkDisabled;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Service\LinkAccessGuard;
use App\Domain\Report\Port\ReportRepository;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Trust\Port\TrustRequestRepository;
use App\Domain\Instance\Service\SafeBrowsingKeyCheck;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Tests of LinkAccessGuard, with a link whose API key is known.
 */
final class LinkAccessGuardTest extends TestCase
{
    private const string API_KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa=';

    private ApiKeyAuditSpy $audit;

    private LinkAccessGuard $guard;

    private Link $link;

    private int $pendingReports = 0;

    private InMemoryInstanceSettingsRepository $settings;

    protected function setUp(): void
    {
        $this->audit = new ApiKeyAuditSpy();
        $this->settings = new InMemoryInstanceSettingsRepository();

        $reports = $this->createStub(ReportRepository::class);
        $reports->method('countPending')->willReturnCallback(fn (): int => $this->pendingReports);

        $this->guard = new LinkAccessGuard(
            $this->audit,
            $reports,
            $this->createStub(TrustRequestRepository::class),
            new InstanceSettingsService(
                $this->settings,
                new InMemoryLinkRepository(),
                new SafeBrowsingKeyCheck($this->createStub(ThreatChecker::class))
            )
        );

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
        $this->link->moderation->reported = true;

        try {
            $this->guard->checkManagement($caller, $this->link);
            self::fail('A reported link is managed.');
        } catch (LinkReported) {
            $this->link->enabled = false;
        }

        $this->expectException(LinkDisabled::class);

        $this->guard->checkManagement($caller, $this->link);
    }

    public function testReportedTrustedLink(): void
    {
        $caller = new Caller(authorization: 'Bearer ' . self::API_KEY);

        $this->link->moderation->reported = true;
        $this->link->trust->grant(TrustSource::Administrator);

        $this->guard->checkManagement($caller, $this->link);
        $this->guard->checkOwnership($caller, $this->link);

        $this->link->trust->withdraw();

        $this->expectException(LinkReported::class);

        $this->guard->checkOwnership($caller, $this->link);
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
            self::assertEquals($this->link->apiKey->expiresAt->modify('+30 days'), $exception->rotationDeadline);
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

    /**
     * A pending report stops every action of the owner, on a trusted link too, but neither the reading nor the
     *  administrator, and only while the administrator keeps the rule on.
     */
    public function testFrozenLink(): void
    {
        $caller = new Caller(authorization: 'Bearer ' . self::API_KEY);
        $checks = [
            $this->guard->checkManagement(...),
            $this->guard->checkEditing(...),
            $this->guard->checkRotation(...),
            $this->guard->checkOwnership(...)
        ];

        $this->pendingReports = 1;
        $this->link->trust->grant(TrustSource::Administrator);
        $this->guard->checkReading($caller, $this->link);

        foreach ($checks as $check) {
            $check(new Caller(true), $this->link);

            try {
                $check($caller, $this->link);
                self::fail('The owner acts on a link whose report waits for its review.');
            } catch (LinkFrozen $exception) {
                self::assertSame('frozen', $exception->getMessage());
            }
        }

        $this->settings->settings->links->reports->freezeLinks = false;

        foreach ($checks as $check) {
            $check($caller, $this->link);
        }
    }

    public function testGracePeriodOfTheAdministrator(): void
    {
        $caller = new Caller(authorization: 'Bearer ' . self::API_KEY);
        $this->link->apiKey->expiresAt = new DateTimeImmutable('-31 days');
        $this->settings->settings->links->managementKeys->graceDays = 60;

        $this->guard->checkRotation($caller, $this->link);

        $this->settings->settings->links->managementKeys->graceDays = 7;
        $this->expectException(ApiKeyExpired::class);

        $this->guard->checkRotation($caller, $this->link);
    }
}
