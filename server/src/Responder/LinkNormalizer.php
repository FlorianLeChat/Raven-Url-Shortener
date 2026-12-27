<?php

declare(strict_types=1);

namespace App\Responder;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;

/**
 * Shape of a link in the bodies of the API and in the events of the links (see LinkEventMessage),
 *  its options grouped as in the request body creating it.
 * The API key appears only in the response creating the link, the one request that knows its clear value,
 *  and the webhook secret only in the response of the request that generated it.
 *  The password of the MQTT broker never appears. The reason of the trust, the webhook, the MQTT broker, the
 *  expiration date of the API key and the reminder address are only given to the owner of the link and to the
 *  administrator: anyone else, the reports and the trust requests read them as null, since a webhook or broker
 *  address may hold a token, and the events leave them out.
 */
final class LinkNormalizer
{
    /**
     * Describes the link with its options, its webhook and its MQTT broker.
     * @param bool $isOwnerView Whether the caller sent the API key of the link or is the administrator.
     *
     * @return array{
     *     id: Uuid,
     *     url: string,
     *     slug: string,
     *     enabled: bool,
     *     trusted: bool,
     *     trustedBy: string|null,
     *     reported: bool,
     *     options: array<string, mixed>,
     *     createdAt: DateTimeImmutable,
     *     updatedAt: DateTimeImmutable|null,
     *     visitedAt: DateTimeImmutable|null
     * }
     */
    public static function normalize(Link $link, bool $isOwnerView = false): array
    {
        $webhook = $link->apiKey?->webhook;
        $broker = $link->apiKey?->mqttBroker;

        return [
            'id' => $link->id,
            'url' => $link->url,
            'slug' => $link->slug,
            'enabled' => $link->enabled,
            'trusted' => $link->trust->granted,
            'trustedBy' => $isOwnerView ? $link->trust->source?->value : null,
            'reported' => $link->moderation->reported,
            'options' => [
                'passwordProtected' => $link->password !== null,
                'expiresAt' => $link->expiresAt,
                'visits' => $link->visits,
                'maxVisits' => $link->maxVisits,
                'maxVisitsAction' => $link->maxVisitsAction->value,
                'apiKey' => $link->apiKey?->plainKey,
                'apiKeyExpiresAt' => $isOwnerView ? $link->apiKey?->expiresAt : null,
                'webhook' => $isOwnerView && $webhook !== null ? self::normalizeWebhook($webhook) : null,
                'mqtt' => $isOwnerView && $broker !== null ? self::normalizeMqttBroker($broker) : null,
                'reminder' => $isOwnerView ? self::normalizeReminder($link->apiKey) : null
            ],
            'createdAt' => $link->createdAt,
            'updatedAt' => $link->updatedAt,
            'visitedAt' => $link->visitedAt
        ];
    }

    /**
     * Describes the reminder address of the key and whether its owner confirmed it, null when it has none.
     *
     * @return array{email: string, confirmed: bool}|null
     *
     * @author Claude
     */
    private static function normalizeReminder(?LinkApiKey $apiKey): ?array
    {
        $email = $apiKey?->reminderEmail;

        if ($apiKey === null || $email === null) {
            return null;
        }

        return ['email' => $email, 'confirmed' => $apiKey->reminderConfirmedAt !== null];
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
            'format' => $webhook->format->value,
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
