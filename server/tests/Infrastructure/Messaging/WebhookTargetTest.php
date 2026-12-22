<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Enum\WebhookFormat;
use App\Infrastructure\Messaging\WebhookTarget;

/**
 * Tests of WebhookTarget: what the queue gives back, for a target of this version and for one queued before the
 *  formats existed.
 *
 * @author Claude
 */
final class WebhookTargetTest extends TestCase
{
    public function testUnserialize(): void
    {
        $target = new WebhookTarget('https://discord.com/hook', '', Uuid::v7(), 2, WebhookFormat::Discord, 'fr');

        self::assertEquals($target, unserialize(serialize($target)));

        $properties = ['url' => 'https://example.com', 'secret' => 'key', 'webhookId' => null, 'failures' => 1];
        $class = WebhookTarget::class;
        $queued = sprintf('O:%d:"%s"%s', strlen($class), $class, substr(serialize($properties), 1));

        self::assertEquals(new WebhookTarget('https://example.com', 'key', null, 1), unserialize($queued));
    }
}
