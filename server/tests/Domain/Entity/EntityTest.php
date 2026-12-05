<?php

declare(strict_types=1);

namespace App\Tests\Domain\Entity;

use DateTimeImmutable;
use App\Domain\Entity\Link;
use App\Domain\Entity\Report;
use Symfony\Component\Uid\Uuid;
use PHPUnit\Framework\TestCase;
use App\Domain\Entity\LinkApiKey;

/**
 * Tests of the serialization of the Link, LinkApiKey and Report entities.
 */
final class EntityTest extends TestCase
{
    /**
     * Creates a link holding only the values `toArray()` needs.
     */
    private function createLink(?Uuid $id = null): Link
    {
        $link = new Link($id);
        $link->url = 'https://example.com';
        $link->slug = 'example';

        return $link;
    }

    public function testLink(): void
    {
        $id = Uuid::v7();
        $date = new DateTimeImmutable('2020-01-01 00:00:00');
        $link = $this->createLink($id);
        $link->updatedAt = $date;
        $link->enabled = false;

        $data = $link->toArray();

        self::assertSame($id, $data['id']);
        self::assertSame($link->createdAt, $data['createdAt']);
        self::assertSame($date, $data['updatedAt']);
        self::assertFalse($data['enabled']);
        self::assertFalse($data['reported']);
        self::assertNull($data['options']['apiKey']);
        self::assertSame('expire', $data['options']['maxVisitsAction']);
        self::assertFalse($link->hasReachedMaxVisits());

        $link->maxVisits = 2;
        $link->visits = 2;

        self::assertTrue($link->hasReachedMaxVisits());
    }

    public function testLinkDisclosesOnlyPlainApiKey(): void
    {
        $link = $this->createLink();
        $apiKey = new LinkApiKey();
        $apiKey->key = 'hash';
        $apiKey->link = $link;
        $link->apiKey = $apiKey;

        self::assertNull($link->toArray()['options']['apiKey']);

        $apiKey->plainKey = 'key';

        self::assertSame('key', $link->toArray()['options']['apiKey']);
    }

    public function testApiKey(): void
    {
        $date = new DateTimeImmutable('2020-01-01 00:00:00');
        $apiKey = new LinkApiKey();
        $apiKey->key = 'key';
        $apiKey->link = $this->createLink();
        $apiKey->updatedAt = $date;
        $apiKey->expiresAt = $date;

        $data = $apiKey->toArray();

        self::assertSame($apiKey->id, $data['id']);
        self::assertSame('key', $data['key']);
        self::assertSame('example', $data['link']['slug']);
        self::assertSame($apiKey->createdAt, $data['createdAt']);
        self::assertSame($date, $data['updatedAt']);
        self::assertSame($date, $data['expiresAt']);
    }

    public function testReport(): void
    {
        $date = new DateTimeImmutable('2020-01-01 00:00:00');
        $report = new Report();
        $report->link = $this->createLink();
        $report->reason = 'Spam content';
        $report->updatedAt = $date;

        $data = $report->toArray();

        self::assertSame($report->id, $data['id']);
        self::assertSame('example', $data['link']['slug']);
        self::assertSame('Spam content', $data['reason']);
        self::assertNull($data['email']);
        self::assertSame('pending', $data['status']);
        self::assertNull($data['reviewedAt']);
        self::assertSame($report->createdAt, $data['createdAt']);
        self::assertSame($date, $data['updatedAt']);
    }
}
