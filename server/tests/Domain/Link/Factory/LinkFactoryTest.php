<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Factory;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\Link\Port\ThreatChecker;
use App\Tests\Mock\PlainPasswordHasher;
use App\Domain\Link\Factory\LinkFactory;
use App\Domain\Link\Enum\MaxVisitsAction;
use App\Tests\Mock\InMemoryLinkRepository;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\Exception\UnknownPatchField;
use App\Domain\Instance\Service\SafeBrowsingKeyCheck;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Tests of LinkFactory, with a hasher that only marks the passwords it hashes.
 *
 * @author Florian Trayon
 */
final class LinkFactoryTest extends TestCase
{
    private LinkFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new LinkFactory(new PlainPasswordHasher(), new InstanceSettingsService(
            new InMemoryInstanceSettingsRepository(),
            new InMemoryLinkRepository(),
            new SafeBrowsingKeyCheck($this->createStub(ThreatChecker::class))
        ));
    }

    public function testCreateLink(): void
    {
        $link = $this->factory->create('https://example.com', 'example', new LinkOptions(
            password: 'password',
            expiresAt: new DateTimeImmutable('2023-12-31'),
            maxVisits: 10,
            maxVisitsAction: MaxVisitsAction::Delete
        ));

        self::assertSame('https://example.com', $link->url);
        self::assertSame('example', $link->slug);
        self::assertNull($link->password);
        self::assertTrue($link->enabled);
        self::assertFalse($link->trust->granted);
        self::assertNotNull($link->createdAt);
        self::assertNull($link->updatedAt);
        self::assertSame('2023-12-31', $link->expiresAt->format('Y-m-d'));
        self::assertSame(0, $link->visits);
        self::assertSame(10, $link->maxVisits);
        self::assertSame(MaxVisitsAction::Delete, $link->maxVisitsAction);
    }

    public function testCreateLinkWithoutOptionalValues(): void
    {
        $link = $this->factory->create('https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'example', new LinkOptions());

        self::assertTrue($link->trust->granted);
        self::assertSame(TrustSource::Domain, $link->trust->source);
        self::assertNull($link->password);
        self::assertNull($link->expiresAt);
        self::assertNull($link->maxVisits);
        self::assertSame(MaxVisitsAction::Expire, $link->maxVisitsAction);
    }

    public function testUpdateLink(): void
    {
        $link = $this->factory->create('https://my-example.com', 'example', new LinkOptions(
            expiresAt: new DateTimeImmutable('2023-12-20'),
            maxVisits: 10
        ));

        $link = $this->factory->update($link, 'https://updated.com', 'updated', new LinkOptions());

        self::assertSame('https://updated.com', $link->url);
        self::assertSame('updated', $link->slug);
        self::assertTrue($link->enabled);
        self::assertNotNull($link->createdAt);
        self::assertNotNull($link->updatedAt);
        self::assertNull($link->expiresAt);
        self::assertNull($link->maxVisits);

        $link->trust->grant(TrustSource::Administrator);
        $this->factory->update($link, 'https://updated.com', 'renamed', new LinkOptions());

        self::assertSame(TrustSource::Administrator, $link->trust->source);

        $this->factory->update($link, 'https://moved.com', 'renamed', new LinkOptions());

        self::assertFalse($link->trust->granted);
    }

    public function testApplyPassword(): void
    {
        $link = $this->factory->create('https://example.com', 'example', new LinkOptions());

        $this->factory->applyPassword($link, 'password');
        $this->factory->applyPassword($link, null);

        self::assertSame('hashed:password', $link->password);

        $this->factory->applyPassword($link, '');

        self::assertNull($link->password);
    }

    public function testPatchLink(): void
    {
        $link = $this->factory->create('https://not-my-example.com', 'example', new LinkOptions(
            expiresAt: new DateTimeImmutable('2023-12-30')
        ));
        $this->factory->applyPassword($link, 'password');

        $link = $this->factory->patch($link, 'url', 'https://not-updated.com');

        self::assertSame('https://not-updated.com', $link->url);
        self::assertNull($link->trust->source);
        self::assertSame('example', $link->slug);
        self::assertSame('hashed:password', $link->password);
        self::assertTrue($link->enabled);
        self::assertNotNull($link->createdAt);
        self::assertNotNull($link->updatedAt);
        self::assertSame('2023-12-30', $link->expiresAt->format('Y-m-d'));
    }

    public function testPatchLinkFields(): void
    {
        $link = $this->factory->create('https://example.com', 'example', new LinkOptions());

        $this->factory->patch($link, 'slug', ' patched-slug ');
        $this->factory->patch($link, 'password', 'new-password');
        $this->factory->patch($link, 'expiresAt', '2030-06-15');
        $this->factory->patch($link, 'maxVisits', ' 25 ');

        self::assertSame('patched-slug', $link->slug);
        self::assertSame('hashed:new-password', $link->password);
        self::assertSame('2030-06-15', $link->expiresAt?->format('Y-m-d'));
        self::assertSame(25, $link->maxVisits);
    }

    public function testPatchLinkWithUnknownField(): void
    {
        $link = $this->factory->create('https://example.com', 'example', new LinkOptions());

        $this->expectException(UnknownPatchField::class);
        $this->expectExceptionMessage('unknown_field');

        $this->factory->patch($link, 'enabled', 'false');
    }
}
