<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of an MQTT test on a link without MQTT broker.
 */
final class MqttBrokerMissing extends DomainException
{
    public function __construct()
    {
        parent::__construct('mqtt_missing', translationDomain: 'webhook');
    }
}
