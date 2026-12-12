<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Factory;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Factory\LinkApiKeyFactory;

/**
 * Tests of LinkApiKeyFactory.
 *
 * @author Florian Trayon
 */
final class LinkApiKeyFactoryTest extends TestCase
{
    public function testCreateApiKey(): void
    {
        $apiKey = LinkApiKeyFactory::create(new Link());

        self::assertSame(44, strlen($apiKey->plainKey));
        self::assertSame(hash('sha256', $apiKey->plainKey), $apiKey->key);
        self::assertNotNull($apiKey->createdAt);
        self::assertNull($apiKey->updatedAt);
        self::assertLessThan(new DateTimeImmutable()->modify('+3 months'), $apiKey->expiresAt);
    }

    public function testRotateApiKey(): void
    {
        $apiKey = LinkApiKeyFactory::create(new Link());
        $plainKey = $apiKey->plainKey;

        self::assertNotEquals($apiKey->key, LinkApiKeyFactory::rotate($apiKey)->key);
        self::assertNotSame(hash('sha256', $plainKey), $apiKey->key);
        self::assertNotEquals($apiKey->expiresAt, LinkApiKeyFactory::rotate($apiKey)->expiresAt);
        self::assertNotNull($apiKey->updatedAt);
    }
}
