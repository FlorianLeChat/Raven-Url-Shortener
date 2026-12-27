<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\PublishedMessage;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Contracts\Repository;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;

/**
 * MQTT client of the test environment: it records the messages instead of reaching a broker.
 * A client of the `unreachable.example.com` host fails to connect, like a broker that is down, and one of the
 *  `silent.example.com` host never acknowledges what it receives.
 */
final class MqttClientSpy extends MqttClient
{
    public const string UNREACHABLE_HOST = 'unreachable.example.com';

    public const string SILENT_HOST = 'silent.example.com';

    /**
     * @var array<int, array{topic: string, message: string, qos: int, retain: bool}>
     */
    public array $published = [];

    public ?ConnectionSettings $settings = null;

    public int $loops = 0;

    public function __construct(
        private readonly string $brokerHost,
        int $port,
        private readonly Repository $pendingMessages
    ) {
        parent::__construct($brokerHost, $port, repository: $pendingMessages);
    }

    /**
     * @throws ConnectingToBrokerFailedException When the host is the unreachable one.
     */
    public function connect(?ConnectionSettings $settings = null, bool $useCleanSession = false): void
    {
        if ($this->brokerHost === self::UNREACHABLE_HOST) {
            throw new ConnectingToBrokerFailedException(
                ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_SOCKET_ERROR,
                'Connection refused.'
            );
        }

        $this->settings = $settings;
    }

    public function publish(string $topic, string $message, int $qualityOfService = 0, bool $retain = false): void
    {
        $this->published[] = [
            'topic' => $topic,
            'message' => $message,
            'qos' => $qualityOfService,
            'retain' => $retain
        ];

        if ($this->brokerHost === self::SILENT_HOST) {
            $id = $this->pendingMessages->newMessageId();
            $this->pendingMessages->addPendingOutgoingMessage(
                new PublishedMessage($id, $topic, $message, $qualityOfService, $retain)
            );
        }
    }

    public function loop(bool $allowSleep = true, bool $exitWhenQueuesEmpty = false, ?int $queueWaitLimit = null): void
    {
        $this->loops++;
    }

    public function disconnect(): void
    {
    }
}
