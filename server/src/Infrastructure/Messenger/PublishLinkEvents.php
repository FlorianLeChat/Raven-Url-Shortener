<?php

declare(strict_types=1);

namespace App\Infrastructure\Messenger;

use App\Infrastructure\Notifier\MqttTarget;
use App\Infrastructure\Notifier\LinkEventMessage;

/**
 * Publication of the events of a request on an MQTT broker, over one connection
 *  (see LinkEventDeliveryHandler::publishOnBroker()).
 */
final readonly class PublishLinkEvents
{
    /**
     * @param MqttTarget|null $target Broker of a link, read again at each attempt and used as it is only once
     *  deleted; null for the one of the operator: its settings are read from the configuration of the worker,
     *  so the queue never holds its password.
     * @param LinkEventMessage[] $messages
     */
    public function __construct(
        public ?MqttTarget $target,
        public array $messages
    ) {
    }
}
