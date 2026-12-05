<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Shared\ValidationFailed;

/**
 * Options of the MQTT broker of a link, read from the `mqtt*` keys of the `options` object (see LinkOptions):
 *  the broker URL, the topic, the credentials and the events. A value left out keeps the current one,
 *  an empty URL deletes the broker and an empty username or password removes it.
 */
final readonly class MqttBrokerOptions
{
    /**
     * @param LinkEvent[]|null $events Events of the broker, empty for all of them, null to keep the current ones.
     */
    public function __construct(
        public ?string $url = null,
        public ?string $topic = null,
        public ?string $username = null,
        public ?string $password = null,
        public ?array $events = null
    ) {
    }

    /**
     * Tells whether the request sends any option of the broker.
     */
    public function isChanging(): bool
    {
        $values = [$this->url, $this->topic, $this->username, $this->password, $this->events];

        return array_filter($values, static fn (mixed $value): bool => $value !== null) !== [];
    }

    /**
     * Reads the options of the broker. A broker requires API management, like the webhook.
     * @throws ValidationFailed When an event is unknown, or a URL is given without API management.
     */
    public static function fromInput(OptionsInput $options, bool $apiManagement): self
    {
        $url = $options->getString('mqttUrl');
        $events = $options->has('mqttEvents')
            ? LinkOptions::parseEvents($options->getList('mqttEvents'), 'mqttEvents')
            : null;

        LinkOptions::checkManagement($url, $apiManagement, 'mqttUrl');

        return new self(
            $url,
            $options->getString('mqttTopic'),
            $options->getString('mqttUsername'),
            $options->getString('mqttPassword'),
            $events
        );
    }
}
