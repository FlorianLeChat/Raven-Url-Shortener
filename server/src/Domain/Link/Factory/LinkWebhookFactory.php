<?php

declare(strict_types=1);

namespace App\Domain\Link\Factory;

use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Enum\WebhookFormat;
use App\Domain\Link\ValueObject\LinkOptions;

/**
 * Creates, updates and deletes the webhooks of the links. A webhook dropped from its API key is deleted
 *  by Doctrine (see LinkApiKey).
 */
final class LinkWebhookFactory
{
    /**
     * Points the webhook at an endpoint, which must then prove it accepts the events (see DestinationCheck). A generic
     *  endpoint gets a new secret, disclosed in the response of this request only: the former endpoint must not be able
     *  to sign requests for the new one. The services check no signature, so their webhooks hold no secret.
     *
     * @throws RandomException
     *
     * @author Claude
     */
    private static function point(LinkWebhook $webhook, string $url, WebhookFormat $format): void
    {
        $isSigned = $format === WebhookFormat::Generic;

        $webhook->url = $url;
        $webhook->format = $format;
        $webhook->secret = $isSigned ? SecretKey::generate() : '';
        $webhook->isSecretNew = $isSigned;
        $webhook->needsVerification = true;
    }

    /**
     * Creates the webhook of the link, of the generic format and for every event unless the options say otherwise.
     *
     * @throws RandomException
     */
    private static function create(string $url, LinkOptions $options): LinkWebhook
    {
        $webhook = new LinkWebhook();
        $webhook->events = LinkEvent::toValues($options->webhookEvents ?? []);
        self::point($webhook, trim($url), $options->webhookFormat ?? WebhookFormat::Generic);

        return $webhook;
    }

    /**
     * Updates the webhook and enables it again. The options left out keep their current value.
     *
     * @throws RandomException
     */
    private static function update(LinkWebhook $webhook, LinkOptions $options): void
    {
        $url = $options->webhookUrl !== null ? trim($options->webhookUrl) : $webhook->url;
        $format = $options->webhookFormat ?? $webhook->format;

        if ($url !== $webhook->url || $format !== $webhook->format) {
            self::point($webhook, $url, $format);
        }

        if ($options->webhookEvents !== null) {
            $webhook->events = LinkEvent::toValues($options->webhookEvents);
        }

        $webhook->failures = 0;
        $webhook->updatedAt = new DateTimeImmutable();
    }

    /**
     * Creates, updates or deletes the webhook of the link from its options, before the link is validated:
     *  the webhook URL is checked with the link. A link without API key has no webhook (see LinkOptions).
     * An empty URL deletes the webhook; options left out keep it as it is.
     *
     * @param string $locale Language of the caller, which the messages of the services take.
     * @throws RandomException
     */
    public static function apply(Link $link, LinkOptions $options, string $locale): void
    {
        $apiKey = $link->apiKey;
        $isChanged = $options->webhookUrl !== null
            || $options->webhookEvents !== null
            || $options->webhookFormat !== null;

        if ($apiKey === null || !$isChanged) {
            return;
        }

        if ($options->webhookUrl === '') {
            $apiKey->webhook = null;

            return;
        }

        if ($apiKey->webhook !== null) {
            self::update($apiKey->webhook, $options);
        } elseif ($options->webhookUrl !== null) {
            $apiKey->webhook = self::create($options->webhookUrl, $options);
        }

        if ($apiKey->webhook !== null) {
            $apiKey->webhook->locale = $locale;
        }
    }
}
