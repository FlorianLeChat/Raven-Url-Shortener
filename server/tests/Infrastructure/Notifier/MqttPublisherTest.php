<?php

namespace App\Tests\Infrastructure\Notifier;

use App\Domain\Entity\Link;
use Psr\Log\LoggerInterface;
use App\Domain\Enum\LinkEvent;
use PHPUnit\Framework\TestCase;
use App\Tests\Mock\MqttClientSpy;
use App\Domain\Entity\LinkMqttBroker;
use App\Tests\Mock\DnsRecordResolver;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Infrastructure\Notifier\MqttTarget;
use App\Infrastructure\Notifier\MqttPublisher;
use App\Infrastructure\Notifier\LinkEventMessage;
use App\Infrastructure\Notifier\MqttClientFactory;
use App\Infrastructure\Security\PublicHostChecker;

/**
 * Tests of MqttPublisher with the MQTT clients and the DNS lookups of the test environment.
 */
final class MqttPublisherTest extends TestCase
{
    /**
     * Describes `link.visited` for a link.
     */
    private function createMessage(): LinkEventMessage
    {
        $link = new Link();
        $link->url = 'https://example.com';
        $link->slug = 'example';

        return LinkEventMessage::create(LinkEvent::Visited, $link);
    }

    /**
     * Creates the publisher of an operator broker on the host.
     */
    private function createPublisher(
        string $host,
        MqttClientSpyFactory $factory,
        LoggerInterface $logger
    ): MqttPublisher {
        $target = MqttTarget::forOperator($host, 8883, 'user', 'pass', true, '/etc/ssl/ca.pem', 'raven/', 5, true);

        return new MqttPublisher(true, $target, $logger, $factory, new PublicHostChecker(new DnsRecordResolver()));
    }

    /**
     * Creates the target of a link broker at the URL.
     */
    private function createLinkTarget(string $url): MqttTarget
    {
        $broker = new LinkMqttBroker();
        $broker->url = $url;
        $broker->topic = 'home/raven/';

        return MqttTarget::fromBroker($broker);
    }

    public function testPublishToOperator(): void
    {
        $factory = new MqttClientSpyFactory();
        $message = $this->createMessage();

        $publisher = $this->createPublisher('broker.example.com', $factory, $this->createMock(LoggerInterface::class));
        $publisher->publishToOperator([$message]);

        $client = $factory->clients[0];

        self::assertSame('user', $client->settings?->getUsername());
        self::assertTrue($client->settings?->shouldUseTls());
        self::assertSame('/etc/ssl/ca.pem', $client->settings?->getTlsCertificateAuthorityFile());
        self::assertSame('raven/link/' . $message->linkId->toRfc4122() . '/visited', $client->published[0]['topic']);
        self::assertSame(2, $client->published[0]['qos']);
        self::assertTrue($client->published[0]['retain']);
        self::assertSame(1, $client->loops);
        self::assertTrue($publisher->publish($this->createLinkTarget('mqtts://broker.example.com'), []));
        self::assertSame(8883, new MqttClientFactory()->create('broker.example.com', 8883)->getPort());
    }

    public function testPublishToLinkBroker(): void
    {
        $factory = new MqttClientSpyFactory();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('warning');
        $logger->expects($this->once())->method('error')->with(
            self::stringContains('Failed to publish'),
            self::callback(static fn (array $context): bool => $context['count'] === 1)
        );

        $publisher = $this->createPublisher('mosquitto', $factory, $logger);
        $messages = [$this->createMessage()];
        $privateTarget = $this->createLinkTarget('mqtts://' . DnsRecordResolver::PRIVATE_HOST);
        $unreachableTarget = $this->createLinkTarget('mqtts://' . MqttClientSpy::UNREACHABLE_HOST);

        self::assertTrue($publisher->publish($this->createLinkTarget('mqtts://broker.example.com:8884'), $messages));
        self::assertSame(8884, $factory->clients[0]->getPort());
        self::assertSame('home/raven/visited', $factory->clients[0]->published[0]['topic']);
        self::assertFalse($publisher->publish($privateTarget, $messages));
        self::assertFalse($publisher->publish($this->createLinkTarget('mqtts://10.0.0.1'), $messages));
        self::assertFalse($publisher->publish($unreachableTarget, $messages));
        self::assertCount(2, $factory->clients);
    }
}
