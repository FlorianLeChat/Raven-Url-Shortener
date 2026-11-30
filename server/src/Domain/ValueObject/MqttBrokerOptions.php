<?php

namespace App\Domain\ValueObject;

use App\Domain\Enum\LinkEvent;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Exception\DataValidationException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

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
     *
     * @param InputBag<string|int|float|bool|null> $options
     * @throws DataValidationException When an event is unknown, or a URL is given without API management.
     * @throws BadRequestException When `mqttEvents` is not a list.
     */
    public static function fromOptions(InputBag $options, bool $apiManagement, TranslatorInterface $translator): self
    {
        $read = static fn (string $key): ?string => $options->has($key) ? $options->getString($key) : null;

        $url = $read('mqttUrl');
        $events = $options->has('mqttEvents')
            ? LinkOptions::parseEvents($options->all('mqttEvents'), $translator, 'mqttEvents')
            : null;

        LinkOptions::checkManagement($url, $apiManagement, $translator, 'mqttUrl');

        return new self($url, $read('mqttTopic'), $read('mqttUsername'), $read('mqttPassword'), $events);
    }
}
