<?php

declare(strict_types=1);

namespace App\Tests\Domain\Factory;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use App\Domain\Factory\LinkFactory;
use App\Domain\Enum\MaxVisitsAction;
use App\Domain\ValueObject\LinkOptions;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Tests of LinkFactory.
 */
final class LinkFactoryTest extends TestCase
{
    public function testCreateLink(): void
    {
        $link = LinkFactory::create('https://example.com', 'example', new LinkOptions(
            password: 'password',
            expiresAt: new DateTimeImmutable('2023-12-31'),
            maxVisits: 10,
            maxVisitsAction: MaxVisitsAction::Delete
        ));

        self::assertSame('https://example.com', $link->url);
        self::assertSame('example', $link->slug);
        self::assertStringStartsWith('$2y$', $link->password);
        self::assertTrue($link->enabled);
        self::assertFalse($link->trusted);
        self::assertNotNull($link->createdAt);
        self::assertNull($link->updatedAt);
        self::assertSame('2023-12-31', $link->expiresAt->format('Y-m-d'));
        self::assertSame(0, $link->visits);
        self::assertSame(10, $link->maxVisits);
        self::assertSame(MaxVisitsAction::Delete, $link->maxVisitsAction);
    }

    public function testCreateLinkWithoutOptionalValues(): void
    {
        $link = LinkFactory::create('https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'example', new LinkOptions());

        self::assertTrue($link->trusted);
        self::assertNull($link->password);
        self::assertNull($link->expiresAt);
        self::assertNull($link->maxVisits);
        self::assertSame(MaxVisitsAction::Expire, $link->maxVisitsAction);
    }

    public function testUpdateLink(): void
    {
        $link = LinkFactory::create('https://my-example.com', 'example', new LinkOptions(
            password: 'password',
            expiresAt: new DateTimeImmutable('2023-12-20'),
            maxVisits: 10
        ));
        $hash = $link->password;

        $link = LinkFactory::update($link, 'https://updated.com', 'updated', new LinkOptions());

        self::assertSame('https://updated.com', $link->url);
        self::assertSame('updated', $link->slug);
        self::assertSame($hash, $link->password);
        self::assertTrue($link->enabled);
        self::assertNotNull($link->createdAt);
        self::assertNotNull($link->updatedAt);
        self::assertNull($link->expiresAt);
        self::assertNull($link->maxVisits);

        LinkFactory::update($link, 'https://updated.com', 'updated', new LinkOptions(password: ''));

        self::assertNull($link->password);
    }

    public function testPatchLink(): void
    {
        $link = LinkFactory::create('https://not-my-example.com', 'example', new LinkOptions(
            password: 'password',
            expiresAt: new DateTimeImmutable('2023-12-30')
        ));

        $link = LinkFactory::patch($link, 'url', 'https://not-updated.com');

        self::assertSame('https://not-updated.com', $link->url);
        self::assertSame('example', $link->slug);
        self::assertStringStartsWith('$2y$', $link->password);
        self::assertTrue($link->enabled);
        self::assertNotNull($link->createdAt);
        self::assertNotNull($link->updatedAt);
        self::assertSame('2023-12-30', $link->expiresAt->format('Y-m-d'));
    }

    public function testPatchLinkFields(): void
    {
        $link = LinkFactory::create('https://example.com', 'example', new LinkOptions());

        LinkFactory::patch($link, 'slug', ' patched-slug ');
        LinkFactory::patch($link, 'password', 'new-password');
        LinkFactory::patch($link, 'expiresAt', '2030-06-15');
        LinkFactory::patch($link, 'maxVisits', ' 25 ');

        self::assertSame('patched-slug', $link->slug);
        self::assertTrue(LinkFactory::verifyPassword((string) $link->password, 'new-password'));
        self::assertFalse(LinkFactory::verifyPassword((string) $link->password, 'wrong-password'));
        self::assertSame('2030-06-15', $link->expiresAt?->format('Y-m-d'));
        self::assertSame(25, $link->maxVisits);
    }

    public function testPatchLinkWithUnknownField(): void
    {
        $link = LinkFactory::create('https://example.com', 'example', new LinkOptions());

        $this->expectException(BadRequestHttpException::class);

        LinkFactory::patch($link, 'enabled', 'false');
    }
}
