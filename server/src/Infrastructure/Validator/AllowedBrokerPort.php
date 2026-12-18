<?php

declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * Address of the MQTT broker of a link on a port the settings of the instance allow (see
 *  InstanceSettings::allowsLinkBrokerPort()). It goes on the `url` of a LinkMqttBroker, whose port it reads.
 *
 * @author Claude
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class AllowedBrokerPort extends Constraint
{
    public const string PORT_ERROR = '9b1e5d2a-7c43-4f8e-b6a0-3d5c1e8f2a74';

    protected const array ERROR_NAMES = [
        self::PORT_ERROR => 'PORT_ERROR'
    ];

    public string $message = 'mqtt.port';
}
