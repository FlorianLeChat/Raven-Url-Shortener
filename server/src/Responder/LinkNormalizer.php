<?php

declare(strict_types=1);

namespace App\Responder;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;

/**
 * Shape of a link in the bodies of the API and in the events of the links (see LinkEventMessage),
 *  its options grouped as in the request body creating it.
 * The API key appears only in the response creating the link, the one request that knows its clear value,
 *  and the webhook secret only in the response of the request that generated it.
 *  The password of the MQTT broker never appears.
 */
final class LinkNormalizer
{
    /**
     * Describes the link with its options, its webhook and its MQTT broker.
     *
     * @return array{
     *     id: Uuid,
     *     url: string,
     *     slug: string,
     *     enabled: bool,
     *     trusted: bool,
     *     reported: bool,
     *     options: array<string, mixed>,
     *     createdAt: DateTimeImmutable,
     *     updatedAt: DateTimeImmutable|null,
     *     visitedAt: DateTimeImmutable|null
     * }
     */
    public static function normalize(Link $link): array
    {
        $webhook = $link->apiKey?->webhook;
        $broker = $link->apiKey?->mqttBroker;

        return [
            'id' => $link->id,
            'url' => $link->url,
            'slug' => $link->slug,
            'enabled' => $link->enabled,
            'trusted' => $link->trusted,
            'reported' => $link->reported,
            'options' => [
                'passwordProtected' => $link->password !== null,
                'expiresAt' => $link->expiresAt,
                'visits' => $link->visits,
                'maxVisits' => $link->maxVisits,
                'maxVisitsAction' => $link->maxVisitsAction->value,
                'apiKey' => $link->apiKey?->plainKey,
                'webhook' => $webhook !== null ? self::normalizeWebhook($webhook) : null,
                'mqtt' => $broker !== null ? self::normalizeMqttBroker($broker) : null
            ],
            'createdAt' => $link->createdAt,
            'updatedAt' => $link->updatedAt,
            'visitedAt' => $link->visitedAt
        ];
    }

    /**
     * Describes the webhook, with its secret only when the request generated it.
     *
     * @return array<string, mixed>
     */
    public static function normalizeWebhook(LinkWebhook $webhook): array
    {
        return [
            'url' => $webhook->url,
            'events' => $webhook->events,
            'enabled' => $webhook->isEnabled(),
            'secret' => $webhook->isSecretNew ? $webhook->secret : null
        ];
    }

    /**
     * Describes the MQTT broker, without its password.
     *
     * @return array<string, mixed>
     */
    public static function normalizeMqttBroker(LinkMqttBroker $broker): array
    {
        return [
            'url' => $broker->url,
            'topic' => $broker->topic,
            'username' => $broker->username,
            'events' => $broker->events,
            'enabled' => $broker->isEnabled()
        ];
    }
}
