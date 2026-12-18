<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use PhpMqtt\Client\MqttClient;
use Symfony\Component\Uid\Uuid;
use PhpMqtt\Client\ConnectionSettings;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\Instance\Entity\OperatorMqttSettings;

/**
 * Broker an event is published on: the broker of the operator (see OperatorMqttSettings) or the broker of a link.
 * Its settings are copied when the event is queued: the link and its broker may be deleted before the event goes out.
 */
final readonly class MqttTarget
{
    /**
     * Seconds to connect to the broker and to wait for its answers.
     */
    public const int TIMEOUT = 3;

    /**
     * @param string $topic Prefix of the topics of the operator, topic of the events of a link.
     * @param Uuid|null $brokerId Broker of the link whose failures are counted, null for the operator one.
     * @param int $failures Failures in a row of the broker when the event was queued.
     */
    public function __construct(
        public string $host,
        public int $port,
        public ConnectionSettings $settings,
        public string $topic,
        public int $qualityOfService,
        public bool $retain,
        public ?Uuid $brokerId = null,
        public int $failures = 0
    ) {
    }

    /**
     * Builds the connection settings: the timeouts, the credentials when a username is given, and TLS.
     */
    private static function createSettings(?string $username, ?string $password, bool $useTls): ConnectionSettings
    {
        $settings = new ConnectionSettings()
            ->setConnectTimeout(self::TIMEOUT)
            ->setSocketTimeout(self::TIMEOUT)
            ->setUseTls($useTls);

        if ($username !== null && $username !== '') {
            $settings = $settings->setUsername($username)->setPassword($password);
        }

        return $settings;
    }

    /**
     * Builds the broker of the operator from the settings of the instance. The quality of service is brought back
     *  between 0 and 2, and the certificate of the broker is checked against its certificate authority when one is
     *  set.
     */
    public static function forOperator(OperatorMqttSettings $broker): self
    {
        $settings = self::createSettings($broker->username, $broker->password, $broker->tls);

        if ($broker->tlsCaFile !== '') {
            $settings = $settings->setTlsCertificateAuthorityFile($broker->tlsCaFile);
        }

        $qualityOfService = max(MqttClient::QOS_AT_MOST_ONCE, min(MqttClient::QOS_EXACTLY_ONCE, $broker->qos));
        $topicPrefix = rtrim($broker->topicPrefix, '/');

        return new self($broker->host, $broker->port, $settings, $topicPrefix, $qualityOfService, $broker->retain);
    }

    /**
     * Copies the broker of a link: always over TLS, checked against the certificates of the system,
     *  with a quality of service of 1 so the broker acknowledges each event, and no retained message.
     */
    public static function fromBroker(LinkMqttBroker $broker): self
    {
        return new self(
            $broker->getHost(),
            $broker->getPort(),
            self::createSettings($broker->username, $broker->password, true),
            rtrim($broker->topic, '/'),
            MqttClient::QOS_AT_LEAST_ONCE,
            false,
            $broker->id,
            $broker->failures
        );
    }

    /**
     * Tells whether the broker is the operator one: it may sit on the private network.
     */
    public function isOperator(): bool
    {
        return $this->brokerId === null;
    }

    /**
     * Topic of the event: `<prefix>/link/<id>/<event>` on the operator broker, `<topic>/<event>` on a link broker.
     */
    public function getTopic(LinkEventMessage $message): string
    {
        $event = $message->event->topicName();

        return $this->isOperator()
            ? sprintf('%s/link/%s/%s', $this->topic, $message->linkId->toRfc4122(), $event)
            : sprintf('%s/%s', $this->topic, $event);
    }
}
