<?php

namespace App\Tests\Domain\Factory;

use PHPUnit\Framework\TestCase;
use App\Domain\Factory\LinkFactory;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Tests of LinkFactory.
 */
final class LinkFactoryTest extends TestCase
{
    public function testCreateLink(): void
    {
        $link = LinkFactory::create([
            'url' => 'https://example.com',
            'slug' => 'example',
            'password' => 'password',
            'expiration' => '2023-12-31'
        ]);

        self::assertSame('https://example.com', $link->url);
        self::assertSame('example', $link->slug);
        self::assertStringStartsWith('$2y$', $link->password);
        self::assertTrue($link->enabled);
        self::assertFalse($link->trusted);
        self::assertNotNull($link->createdAt);
        self::assertNull($link->updatedAt);
        self::assertSame('2023-12-31', $link->expiresAt->format('Y-m-d'));
    }

    public function testCreateLinkWithoutOptionalValues(): void
    {
        $link = LinkFactory::create([
            'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'slug' => 'example'
        ]);

        self::assertTrue($link->trusted);
        self::assertNull($link->password);
        self::assertNull($link->expiresAt);
    }

    public function testUpdateLink(): void
    {
        $link = LinkFactory::create([
            'url' => 'https://my-example.com',
            'slug' => 'example',
            'password' => 'password',
            'expiration' => '2023-12-20'
        ]);

        $link = LinkFactory::update($link, [
            'url' => 'https://updated.com',
            'slug' => 'updated',
            'password' => 'password2',
            'expiration' => null
        ]);

        self::assertSame('https://updated.com', $link->url);
        self::assertSame('updated', $link->slug);
        self::assertStringStartsWith('$2y$', $link->password);
        self::assertTrue($link->enabled);
        self::assertNotNull($link->createdAt);
        self::assertNotNull($link->updatedAt);
        self::assertNull($link->expiresAt);
    }

    public function testPatchLink(): void
    {
        $link = LinkFactory::create([
            'url' => 'https://not-my-example.com',
            'slug' => 'example',
            'password' => 'password',
            'expiration' => '2023-12-30'
        ]);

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
        $link = LinkFactory::create([
            'url' => 'https://example.com',
            'slug' => 'example'
        ]);

        LinkFactory::patch($link, 'slug', ' patched-slug ');
        LinkFactory::patch($link, 'password', 'new-password');
        LinkFactory::patch($link, 'expiresAt', '2030-06-15');

        self::assertSame('patched-slug', $link->slug);
        self::assertTrue(LinkFactory::verifyPassword((string) $link->password, 'new-password'));
        self::assertFalse(LinkFactory::verifyPassword((string) $link->password, 'wrong-password'));
        self::assertSame('2030-06-15', $link->expiresAt?->format('Y-m-d'));
    }

    public function testPatchLinkWithUnknownField(): void
    {
        $link = LinkFactory::create([
            'url' => 'https://example.com',
            'slug' => 'example'
        ]);

        $this->expectException(BadRequestHttpException::class);

        LinkFactory::patch($link, 'enabled', 'false');
    }
}
