<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\Contracts\Repository;
use Symfony\Component\Stopwatch\Stopwatch;
use PhpMqtt\Client\Repositories\MemoryRepository;
use App\Infrastructure\Security\PublicHostChecker;
use PhpMqtt\Client\Exceptions\MqttClientException;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Publishes the events of the links on MQTT brokers: the broker of the operator (see MqttTarget::forOperator()) and
 *  those of the link creators. The events of a request share one connection per broker, opened by the worker (see
 *  LinkEventDeliveryHandler). With a quality of service above 0, the client waits up to 3 seconds for the broker to
 *  acknowledge them, and an event it did not acknowledge is a failure. Each failed attempt is logged at `warning`, a
 *  publication at `debug`, with its duration. The logs name the host of the broker only.
 * The broker of a link must resolve to public addresses only (see PublicHostChecker), is reached at the address
 *  checked, so a DNS answer changed meanwhile cannot lead to the private network (see PinnedMqttClient), and must
 *  listen on a port the settings of the instance allow at the time of the publication, so a broker saved before the
 *  administrator restricted the ports receives nothing more (see LinkSettings::allowsBrokerPort()).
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
     * Finds the public address of the broker of a link, when its port is allowed. A refusal is logged at
     *  `warning`.
     *
     * @return string|null Null when the broker may not be reached.
     *
     * @author Claude
     */
    private function findAllowedAddress(MqttTarget $target): ?string
    {
        if (!$this->settings->get()->links->allowsBrokerPort($target->port)) {
            $this->logger->warning('MQTT broker {host} refused: port {port} is not allowed.', [
                'host' => $target->host,
                'port' => $target->port
            ]);

            return null;
        }

        $address = $this->hostChecker->findPublicAddress($target->host);

        if ($address === null) {
            $this->logger->warning('MQTT broker {host} refused: not a public address.', ['host' => $target->host]);
        }

        return $address;
    }

    /**
     * Waits for the broker to acknowledge the events. The client gives up after a while without an error: the events
     *  left in its queue tell it.
     *
     * @throws MqttClientException When an event is not acknowledged in time.
     *
     * @author Claude
     */
    private static function waitForAcknowledgments(MqttClient $client, Repository $repository): void
    {
        $client->loop(true, true, MqttTarget::TIMEOUT);

        $pending = $repository->countPendingOutgoingMessages();

        if ($pending > 0) {
            throw new MqttClientException(sprintf('%d event(s) not acknowledged in time.', $pending));
        }
    }

    /**
     * Publishes the events on the broker over a single connection. The broker of the operator may sit on the private
     *  network, so its address is not checked.
     *
     * @param LinkEventMessage[] $messages
     * @return bool Whether every event was published, and acknowledged with a quality of service above 0.
     */
    public function publish(MqttTarget $target, array $messages): bool
    {
        if ($messages === []) {
            return true;
        }

        $address = $target->isOperator() ? null : $this->findAllowedAddress($target);

        if ($address === null && !$target->isOperator()) {
            return false;
        }

        $timer = new Stopwatch(true)->start('mqtt');

        $repository = new MemoryRepository();

        try {
            $client = $this->clientFactory->create($target->host, $target->port, $repository, $address);
            $client->connect($target->settings, true);

            foreach ($messages as $message) {
                $topic = $target->getTopic($message);

                $client->publish($topic, $message->toJson(), $target->qualityOfService, $target->retain);
            }

            if ($target->qualityOfService > 0) {
                self::waitForAcknowledgments($client, $repository);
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
