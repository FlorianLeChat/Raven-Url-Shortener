<?php

namespace App\Tests\Domain\Factory;

use DateTimeImmutable;
use App\Domain\Entity\Link;
use PHPUnit\Framework\TestCase;
use App\Domain\Factory\LinkApiKeyFactory;

/**
 * Tests of LinkApiKeyFactory.
 */
final class LinkApiKeyFactoryTest extends TestCase
{
    public function testCreateApiKey(): void
    {
        $apiKey = LinkApiKeyFactory::create($this->createMock(Link::class));

        self::assertSame(44, strlen($apiKey->plainKey));
        self::assertSame(hash('sha256', $apiKey->plainKey), $apiKey->key);
        self::assertNotNull($apiKey->createdAt);
        self::assertNull($apiKey->updatedAt);
        self::assertLessThan(new DateTimeImmutable()->modify('+3 months'), $apiKey->expiresAt);
    }

    public function testRotateApiKey(): void
    {
        $apiKey = LinkApiKeyFactory::create($this->createMock(Link::class));
        $plainKey = $apiKey->plainKey;

        self::assertNotEquals($apiKey->key, LinkApiKeyFactory::rotate($apiKey)->key);
        self::assertNotSame(hash('sha256', $plainKey), $apiKey->key);
        self::assertNotEquals($apiKey->expiresAt, LinkApiKeyFactory::rotate($apiKey)->expiresAt);
        self::assertNotNull($apiKey->updatedAt);
    }
}
