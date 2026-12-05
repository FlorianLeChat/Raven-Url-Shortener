<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Infrastructure\Logging\LogSanitizer;
use App\Infrastructure\Security\PublicHostChecker;
use PhpMqtt\Client\Exceptions\MqttClientException;

/**
 * Publishes the events of the links on MQTT brokers: the broker of the operator (see MqttTarget::forOperator())
 *  and those of the link creators. The events of a request share one connection per broker, opened by the worker
 *  (see LinkEventDeliveryHandler). With a quality of service above 0, the client waits up to 3 seconds
 *  for the broker to acknowledge them. Each failed attempt is logged at `warning`, a publication at `debug`,
 *  with its duration. The logs name the host of the broker only.
 * The broker of a link must resolve to public addresses only (see PublicHostChecker).
 */
final readonly class MqttPublisher
{
    /**
     * @param bool $isEnabled Whether the operator enabled its broker (`ADMIN_MQTT_ENABLED`).
     */
    public function __construct(
        private bool $isEnabled,
        private LoggerInterface $logger,
        private MqttClientFactory $clientFactory,
        private PublicHostChecker $hostChecker
    ) {
    }

    /**
     * Tells whether the operator enabled its broker (`ADMIN_MQTT_ENABLED`).
     */
    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    /**
     * Publishes the events on the broker over a single connection.
     *
     * @param LinkEventMessage[] $messages
     * @return bool Whether every event was published.
     */
    public function publish(MqttTarget $target, array $messages): bool
    {
        if ($messages === []) {
            return true;
        }

        if (!$target->isOperator() && !$this->hostChecker->isPublic($target->host)) {
            $this->logger->warning('MQTT broker {host} refused: not a public address.', ['host' => $target->host]);

            return false;
        }

        $timer = new Stopwatch(true)->start('mqtt');

        try {
            $client = $this->clientFactory->create($target->host, $target->port);
            $client->connect($target->settings, true);

            foreach ($messages as $message) {
                $topic = $target->getTopic($message);

                $client->publish($topic, $message->toJson(), $target->qualityOfService, $target->retain);
            }

            if ($target->qualityOfService > 0) {
                $client->loop(true, true, MqttTarget::TIMEOUT);
            }

            $client->disconnect();
        } catch (MqttClientException $exception) {
            $this->logger->warning('Failed to publish {count} event(s) on the MQTT broker {host}: {message}', [
                'count' => count($messages),
                'host' => $target->host,
                'message' => LogSanitizer::text($exception->getMessage()),
                'duration_ms' => $timer->getDuration()
            ]);

            return false;
        }

        $this->logger->debug('Published {count} event(s) on the MQTT broker {host}.', [
            'count' => count($messages),
            'host' => $target->host,
            'duration_ms' => $timer->getDuration()
        ]);

        return true;
    }
}
