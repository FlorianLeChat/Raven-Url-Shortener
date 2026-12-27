<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\Contracts\Repository;
use App\Infrastructure\Messaging\MqttClientFactory;

/**
 * MQTT client factory of the test environment: it hands out spies and keeps them, so the tests can read
 *  what each broker received.
 */
final class MqttClientSpyFactory extends MqttClientFactory
{
    /**
     * @var MqttClientSpy[] Clients created, in order.
     */
    public array $clients = [];

    /**
     * @var array<int, string|null> Address each client was told to connect to, in the order of the clients.
     *
     * @author Claude
     */
    public array $addresses = [];

    public function create(string $host, int $port, Repository $repository, ?string $address = null): MqttClient
    {
        $client = new MqttClientSpy($host, $port, $repository);
        $this->clients[] = $client;
        $this->addresses[] = $address;

        return $client;
    }

    /**
     * Topics published on the brokers of the host, in order.
     *
     * @return string[]
     */
    public function getTopics(string $host): array
    {
        $topics = [];

        foreach ($this->clients as $client) {
            if ($client->getHost() === $host) {
                $topics = [...$topics, ...array_column($client->published, 'topic')];
            }
        }

        return $topics;
    }
}
