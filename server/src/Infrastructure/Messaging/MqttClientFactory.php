<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\Exceptions\ProtocolNotSupportedException;

/**
 * Creates a client for each broker the events go to: the broker of the operator and those of the link creators.
 */
class MqttClientFactory
{
    /**
     * Creates the client of the broker, not connected yet.
     * @throws ProtocolNotSupportedException
     */
    public function create(string $host, int $port): MqttClient
    {
        return new MqttClient($host, $port);
    }
}
