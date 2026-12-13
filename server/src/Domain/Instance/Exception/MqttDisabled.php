<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

/**
 * Refusal of a request while the administrator has closed the MQTT brokers of the links.
 *
 * @author Claude
 */
final class MqttDisabled extends FeatureDisabled
{
    public function __construct()
    {
        parent::__construct('mqtt_disabled', translationDomain: 'instance');
    }
}
