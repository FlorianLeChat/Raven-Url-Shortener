<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use DateTimeImmutable;
use DateTimeInterface;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkNormalizer;
use App\Domain\Link\Enum\LinkEvent;

/**
 * Event of a link as the webhooks and the MQTT brokers receive it, built when the event happens:
 *  a link deleted meanwhile is still described as it was.
 * The link is described as the API describes it (see LinkNormalizer), without its API key, the expiration date of that
 *  key, its webhook, its MQTT broker and its reminder address. Nothing describes the visitor: no IP address,
 *  no user agent.
 */
final readonly class LinkEventMessage
{
    /**
     * @param Uuid $id Identifier of the event, the same for every destination, so a receiver can drop a duplicate.
     * @param string $environment Deployment the event comes from (`ENVIRONMENT`), such as `production`.
     * @param string $version Version of the API that sent the event (`VERSION`).
     * @param array<string, mixed> $link
     * @param array<string, mixed> $data Details of the event, such as the fields an update changed.
     */
    public function __construct(
        public Uuid $id,
        public string $environment,
        public string $version,
        public LinkEvent $event,
        public DateTimeImmutable $occurredAt,
        public Uuid $linkId,
        public array $link,
        public array $data
    ) {
    }

    /**
     * Describes the event of the link as it is now, sent from the given deployment and version of the API.
     *
     * @param array<string, mixed> $data
     */
    public static function create(
        LinkEvent $event,
        Link $link,
        string $environment,
        string $version,
        array $data = []
    ): self {
        $values = LinkNormalizer::normalize($link);
        unset(
            $values['trustedBy'],
            $values['options']['apiKey'],
            $values['options']['apiKeyExpiresAt'],
            $values['options']['webhook'],
            $values['options']['mqtt'],
            $values['options']['reminder']
        );

        return new self(Uuid::v7(), $environment, $version, $event, new DateTimeImmutable(), $link->id, $values, $data);
    }

    /**
     * Encodes the body of the event in JSON, dates in ISO 8601.
     */
    public function toJson(): string
    {
        return (string) json_encode([
            'id' => $this->id,
            'environment' => $this->environment,
            'version' => $this->version,
            'event' => $this->event->value,
            'occurredAt' => $this->occurredAt->format(DateTimeInterface::ATOM),
            'link' => $this->link,
            'data' => $this->data
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
