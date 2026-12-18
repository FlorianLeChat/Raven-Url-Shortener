<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Infrastructure\Security\PublicHostChecker;
use PhpMqtt\Client\Exceptions\MqttClientException;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Publishes the events of the links on MQTT brokers: the broker of the operator (see MqttTarget::forOperator())
 *  and those of the link creators. The events of a request share one connection per broker, opened by the worker
 *  (see LinkEventDeliveryHandler). With a quality of service above 0, the client waits up to 3 seconds
 *  for the broker to acknowledge them. Each failed attempt is logged at `warning`, a publication at `debug`,
 *  with its duration. The logs name the host of the broker only.
 * The broker of a link must resolve to public addresses only (see PublicHostChecker), and listen on a port the
 *  settings of the instance allow at the time of the publication, so a broker saved before the administrator
 *  restricted the ports receives nothing more (see InstanceSettings::allowsLinkBrokerPort()).
 */
final readonly class MqttPublisher
{
    public function __construct(
        private LoggerInterface $logger,
        private MqttClientFactory $clientFactory,
        private PublicHostChecker $hostChecker,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Tells whether the broker may be reached: always for the one of the operator, which may sit on the private
     *  network; for the one of a link, when its port is allowed and its host resolves to public addresses only.
     *  A refusal is logged at `warning`.
     *
     * @author Claude
     */
    private function isReachable(MqttTarget $target): bool
    {
        if ($target->isOperator()) {
            return true;
        }

        if (!$this->settings->get()->allowsLinkBrokerPort($target->port)) {
            $this->logger->warning('MQTT broker {host} refused: port {port} is not allowed.', [
                'host' => $target->host,
                'port' => $target->port
            ]);

            return false;
        }

        if (!$this->hostChecker->isPublic($target->host)) {
            $this->logger->warning('MQTT broker {host} refused: not a public address.', ['host' => $target->host]);

            return false;
        }

        return true;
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

        if (!$this->isReachable($target)) {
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
                'message' => $exception->getMessage(),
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
