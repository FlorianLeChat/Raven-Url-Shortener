<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use Symfony\Component\Messenger\Envelope;
use App\Infrastructure\Messaging\WebhookTarget;
use App\Infrastructure\Messaging\LinkEventMessage;
use App\Infrastructure\Messaging\DeliverLinkEvent;
use App\Infrastructure\Messaging\EncryptedMessageSerializer;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;

/**
 * Tests of EncryptedMessageSerializer with the `ENCRYPTION_KEY` of `phpunit.xml`.
 */
final class EncryptedMessageSerializerTest extends TestCase
{
    public function testEncryptQueuedMessages(): void
    {
        $link = new Link();
        $link->url = 'https://example.com';
        $link->slug = 'example';

        $message = LinkEventMessage::create(LinkEvent::Visited, $link, 'test', '1.4.0');
        $target = new WebhookTarget('https://webhook.example.com/hook', 'webhook_secret');
        $serializer = new EncryptedMessageSerializer((string) $_ENV['ENCRYPTION_KEY']);
        $encodedEnvelope = $serializer->encode(new Envelope(new DeliverLinkEvent($target, $message)));

        self::assertStringStartsWith('enc:v1:', $encodedEnvelope['body']);
        self::assertStringNotContainsString('webhook_secret', $encodedEnvelope['body']);

        $delivery = $serializer->decode($encodedEnvelope)->getMessage();

        self::assertInstanceOf(DeliverLinkEvent::class, $delivery);
        self::assertSame('webhook_secret', $delivery->target?->secret);

        foreach (['O:8:"stdClass":0:{}', 'enc:v1:altered'] as $body) {
            try {
                $serializer->decode(['body' => $body]);
                self::fail('The body was decoded.');
            } catch (MessageDecodingFailedException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }
}
