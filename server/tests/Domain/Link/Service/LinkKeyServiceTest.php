<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Tests\Mock\ApiKeyAuditSpy;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Port\ThreatChecker;
use App\Tests\Mock\InMemoryLinkRepository;
use App\Domain\Link\Service\LinkKeyService;
use App\Domain\Link\Service\ManagementKeys;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\Service\LinkAccessGuard;
use App\Domain\Report\Port\ReportRepository;
use App\Tests\Mock\InMemoryApiKeyRepository;
use App\Domain\Link\Exception\ManagementKeyFull;
use App\Domain\Trust\Port\TrustRequestRepository;
use App\Domain\Instance\Service\SafeBrowsingKeyCheck;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Tests of LinkKeyService and ManagementKeys when another request changes the keys between their first checks and the
 *  lock: `first` and `second` share a key, `third` has its own.
 *
 * @author Claude
 */
final class LinkKeyServiceTest extends TestCase
{
    private const string SHARED_KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa=';

    private const string OTHER_KEY = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb=';

    private Link $first;

    private Link $second;

    private Link $third;

    private InMemoryApiKeyRepository $apiKeys;

    private InMemoryInstanceSettingsRepository $settings;

    private ManagementKeys $managementKeys;

    private LinkKeyService $service;

    protected function setUp(): void
    {
        $sharedKey = self::createApiKey(self::SHARED_KEY);

        $this->first = self::createLink('first', $sharedKey);
        $this->second = self::createLink('second', $sharedKey);
        $this->third = self::createLink('third', self::createApiKey(self::OTHER_KEY));
        $this->apiKeys = new InMemoryApiKeyRepository([$this->first, $this->second, $this->third]);
        $this->settings = new InMemoryInstanceSettingsRepository();

        $audit = new ApiKeyAuditSpy();
        $links = new InMemoryLinkRepository();
        $settings = new InstanceSettingsService(
            $this->settings,
            $links,
            new SafeBrowsingKeyCheck($this->createStub(ThreatChecker::class))
        );

        $this->managementKeys = new ManagementKeys($audit, $links, $this->apiKeys, $settings);
        $this->service = new LinkKeyService(
            $links,
            $this->apiKeys,
            $this->managementKeys,
            new LinkAccessGuard(
                $audit,
                $this->createStub(ReportRepository::class),
                $this->createStub(TrustRequestRepository::class),
                $settings
            ),
            $this->createStub(LinkEventPublisher::class)
        );
    }

    private static function createApiKey(string $plainKey): LinkApiKey
    {
        $apiKey = new LinkApiKey();
        $apiKey->key = SecretKey::hash($plainKey);
        $apiKey->expiresAt = new DateTimeImmutable('+1 month');

        return $apiKey;
    }

    private static function createLink(string $slug, LinkApiKey $apiKey): Link
    {
        $link = new Link();
        $link->slug = $slug;
        $link->apiKey = $apiKey;

        return $link;
    }

    public function testAttachALinkMovedMeanwhile(): void
    {
        $sharedKey = $this->first->apiKey;
        $this->apiKeys->meanwhile = function (): void {
            $this->first->apiKey = self::createApiKey(str_repeat('c', 43) . '=');
        };

        try {
            $caller = new Caller(authorization: 'Bearer ' . self::SHARED_KEY);
            $this->service->attach($caller, $this->first, self::OTHER_KEY);
            self::fail('A link that left its key is moved with it.');
        } catch (InvalidApiKey) {
            self::assertNotSame($sharedKey, $this->first->apiKey);
            self::assertNotSame($this->third->apiKey, $this->first->apiKey);
        }
    }

    public function testAttachToAKeyDeletedMeanwhile(): void
    {
        $this->apiKeys->meanwhile = function (): void {
            $this->third->apiKey = null;
        };

        $this->expectException(InvalidApiKey::class);

        $this->service->attach(new Caller(authorization: 'Bearer ' . self::SHARED_KEY), $this->first, self::OTHER_KEY);
    }

    public function testDetachALinkLeftAloneMeanwhile(): void
    {
        $sharedKey = $this->first->apiKey;

        $this->service->detach(new Caller(authorization: 'Bearer ' . self::SHARED_KEY), $this->first);

        self::assertNotSame($sharedKey, $this->first->apiKey);
        self::assertNotNull($this->first->apiKey->plainKey);
        self::assertSame($sharedKey, $this->second->apiKey);
    }

    public function testCreateOnAKeyFilledMeanwhile(): void
    {
        $sharedKey = $this->first->apiKey;
        $this->settings->settings->links->maxLinksPerKey = 3;
        $this->managementKeys->ensureCapacity($sharedKey);
        $this->apiKeys->meanwhile = function () use ($sharedKey): void {
            $this->third->apiKey = $sharedKey;
        };

        try {
            $this->managementKeys->saveNewLink(self::createLink('fourth', $sharedKey), $sharedKey);
            self::fail('A creation goes past the cap.');
        } catch (ManagementKeyFull $exception) {
            self::assertSame(['%limit%' => 3], $exception->toMessage()->parameters);
        }
    }
}
