<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\Contracts\Repository;
use PhpMqtt\Client\Exceptions\ProtocolNotSupportedException;

/**
 * Creates a client for each broker the events go to: the broker of the operator and those of the link creators.
 */
class MqttClientFactory
{
    /**
     * Creates the client of the broker, not connected yet.
     * @param Repository $repository Where the client keeps the messages the broker has not acknowledged yet.
     * @param string|null $address IP address to connect to, null to resolve the host at the connection.
     * @throws ProtocolNotSupportedException
     */
    public function create(string $host, int $port, Repository $repository, ?string $address = null): MqttClient
    {
        return $address !== null
            ? new PinnedMqttClient($host, $port, $repository, $address)
            : new MqttClient($host, $port, repository: $repository);
    }
}
