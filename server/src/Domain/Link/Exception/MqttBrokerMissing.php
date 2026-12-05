<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal of an MQTT test on a link without MQTT broker.
 */
final class MqttBrokerMissing extends LinkOptionMissing
{
    public function __construct()
    {
        parent::__construct('mqtt_missing', translationDomain: 'webhook');
    }
}
