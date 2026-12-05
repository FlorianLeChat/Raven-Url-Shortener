<?php

declare(strict_types=1);

namespace App\Domain\Link\Factory;

use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\Link\ValueObject\MqttBrokerOptions;

/**
 * Creates, updates and deletes the MQTT brokers of the links. A broker dropped from its API key is deleted
 *  by Doctrine (see LinkApiKey).
 */
final class LinkMqttBrokerFactory
{
    /**
     * Reads an optional credential: null keeps the current value, an empty string removes it.
     */
    private static function readCredential(?string $value, ?string $current): ?string
    {
        if ($value === null) {
            return $current;
        }

        return $value !== '' ? $value : null;
    }

    /**
     * Creates the broker, to be checked before the link is saved. A topic left out fails the validation.
     */
    public static function create(MqttBrokerOptions $options): LinkMqttBroker
    {
        $broker = new LinkMqttBroker();
        $broker->url = trim((string) $options->url);
        $broker->topic = trim((string) $options->topic);
        $broker->username = self::readCredential($options->username, null);
        $broker->password = self::readCredential($options->password, null);
        $broker->events = LinkEvent::toValues($options->events ?? []);
        $broker->isChanged = true;

        return $broker;
    }

    /**
     * Updates the broker with the options given and enables it again. A new URL, topic or credential
     *  has the broker checked again before the link is saved.
     */
    public static function update(LinkMqttBroker $broker, MqttBrokerOptions $options): LinkMqttBroker
    {
        $before = [$broker->url, $broker->topic, $broker->username, $broker->password];

        $broker->url = $options->url !== null ? trim($options->url) : $broker->url;
        $broker->topic = $options->topic !== null ? trim($options->topic) : $broker->topic;
        $broker->username = self::readCredential($options->username, $broker->username);
        $broker->password = self::readCredential($options->password, $broker->password);
        $broker->isChanged = $before !== [$broker->url, $broker->topic, $broker->username, $broker->password];

        if ($options->events !== null) {
            $broker->events = LinkEvent::toValues($options->events);
        }

        $broker->failures = 0;
        $broker->updatedAt = new DateTimeImmutable();

        return $broker;
    }

    /**
     * Creates, updates or deletes the broker of the link from its options, before the link is validated:
     *  the broker is checked with the link. A link without API key has no broker (see LinkOptions).
     * An empty URL deletes the broker; options left out keep it as it is.
     */
    public static function apply(Link $link, MqttBrokerOptions $options): void
    {
        $apiKey = $link->apiKey;

        if ($apiKey === null || !$options->isChanging()) {
            return;
        }

        $broker = $apiKey->mqttBroker;

        if ($options->url === '') {
            $apiKey->mqttBroker = null;
        } elseif ($broker !== null) {
            self::update($broker, $options);
        } elseif ($options->url !== null) {
            $apiKey->mqttBroker = self::create($options);
        }
    }
}
