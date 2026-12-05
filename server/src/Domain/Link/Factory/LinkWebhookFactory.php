<?php

declare(strict_types=1);

namespace App\Domain\Link\Factory;

use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\ValueObject\LinkOptions;

/**
 * Creates, updates and deletes the webhooks of the links. A webhook dropped from its API key is deleted
 *  by Doctrine (see LinkApiKey).
 */
final class LinkWebhookFactory
{
    /**
     * Creates the webhook of the link with a new secret, disclosed in the response of this request only.
     *
     * @param LinkEvent[] $events
     * @throws RandomException
     */
    public static function create(string $url, array $events): LinkWebhook
    {
        $webhook = new LinkWebhook();
        $webhook->url = trim($url);
        $webhook->events = LinkEvent::toValues($events);
        $webhook->secret = SecretKey::generate();
        $webhook->isSecretNew = true;

        return $webhook;
    }

    /**
     * Updates the webhook and enables it again. A new URL gets a new secret: the former endpoint must not
     *  be able to sign requests for the new one.
     *
     * @param string|null $url New URL, null to keep the current one.
     * @param LinkEvent[]|null $events New events, null to keep the current ones.
     * @throws RandomException
     */
    public static function update(LinkWebhook $webhook, ?string $url, ?array $events): LinkWebhook
    {
        $url = $url !== null ? trim($url) : $webhook->url;

        if ($url !== $webhook->url) {
            $webhook->url = $url;
            $webhook->secret = SecretKey::generate();
            $webhook->isSecretNew = true;
        }

        if ($events !== null) {
            $webhook->events = LinkEvent::toValues($events);
        }

        $webhook->failures = 0;
        $webhook->updatedAt = new DateTimeImmutable();

        return $webhook;
    }

    /**
     * Creates, updates or deletes the webhook of the link from its options, before the link is validated:
     *  the webhook URL is checked with the link. A link without API key has no webhook (see LinkOptions).
     * An empty URL deletes the webhook; options left out keep it as it is.
     * @throws RandomException
     */
    public static function apply(Link $link, LinkOptions $options): void
    {
        $apiKey = $link->apiKey;

        if ($apiKey === null) {
            return;
        }

        $webhook = $apiKey->webhook;
        $isChanged = $options->webhookUrl !== null || $options->webhookEvents !== null;

        if ($options->webhookUrl === '') {
            $apiKey->webhook = null;

            return;
        }

        if ($webhook === null && $options->webhookUrl !== null) {
            $apiKey->webhook = self::create($options->webhookUrl, $options->webhookEvents ?? []);
        } elseif ($webhook !== null && $isChanged) {
            self::update($webhook, $options->webhookUrl, $options->webhookEvents);
        }
    }
}
