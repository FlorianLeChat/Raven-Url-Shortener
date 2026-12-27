<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Tests\Mock\MqttClientSpy;
use App\Domain\Link\Enum\LinkEvent;
use App\Tests\Mock\DnsRecordResolver;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Infrastructure\Messaging\MqttTarget;
use App\Infrastructure\Messaging\MqttPublisher;
use PhpMqtt\Client\Repositories\MemoryRepository;
use App\Infrastructure\Messaging\LinkEventMessage;
use App\Infrastructure\Security\PublicHostChecker;
use App\Infrastructure\Messaging\MqttClientFactory;
use App\Domain\Instance\Entity\OperatorMqttSettings;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;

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

        return LinkEventMessage::create(LinkEvent::Visited, $link, 'test', '1.4.0');
    }

    /**
     * Creates the publisher with the MQTT clients of the factory and the settings of the instance, the defaults
     *  when none are given.
     */
    private function createPublisher(
        MqttClientSpyFactory $factory,
        LoggerInterface $logger,
        InMemoryInstanceSettingsRepository $settings = new InMemoryInstanceSettingsRepository()
    ): MqttPublisher {
        return new MqttPublisher($logger, $factory, new PublicHostChecker(new DnsRecordResolver()), $settings);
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

        $broker = new OperatorMqttSettings();
        $broker->host = 'broker.example.com';
        $broker->port = 8883;
        $broker->username = 'user';
        $broker->password = 'pass';
        $broker->tls = true;
        $broker->tlsCaFile = '/etc/ssl/ca.pem';
        $broker->topicPrefix = 'raven/';
        $broker->qos = 2;
        $broker->retain = true;

        $target = MqttTarget::forOperator($broker);
        $publisher = $this->createPublisher($factory, $this->createStub(LoggerInterface::class));

        self::assertTrue($publisher->publish($target, [$message]));

        $client = $factory->clients[0];

        self::assertSame('user', $client->settings?->getUsername());
        self::assertTrue($client->settings?->shouldUseTls());
        self::assertSame('/etc/ssl/ca.pem', $client->settings?->getTlsCertificateAuthorityFile());
        self::assertSame('raven/link/' . $message->linkId->toRfc4122() . '/visited', $client->published[0]['topic']);
        self::assertSame(2, $client->published[0]['qos']);
        self::assertStringContainsString('"environment":"test","version":"1.4.0"', $client->published[0]['message']);
        self::assertTrue($client->published[0]['retain']);
        self::assertSame(1, $client->loops);
        self::assertTrue($publisher->publish($this->createLinkTarget('mqtts://broker.example.com'), []));
        self::assertSame([null], $factory->addresses);

        $client = new MqttClientFactory()->create('broker.example.com', 8883, new MemoryRepository());

        self::assertSame(8883, $client->getPort());
    }

    public function testPublishToLinkBroker(): void
    {
        $factory = new MqttClientSpyFactory();
        $logger = $this->createMock(LoggerInterface::class);
        $warnings = [];
        $logger->expects($this->exactly(5))->method('warning')->willReturnCallback(
            static function (string $message, array $context) use (&$warnings): void {
                $warnings[] = [$message, $context['count'] ?? null, $context['message'] ?? null];
            }
        );

        $settings = new InMemoryInstanceSettingsRepository();
        $publisher = $this->createPublisher($factory, $logger, $settings);
        $messages = [$this->createMessage()];
        $otherPortTarget = $this->createLinkTarget('mqtts://broker.example.com:8884');
        $privateTarget = $this->createLinkTarget('mqtts://' . DnsRecordResolver::PRIVATE_HOST);
        $unreachableTarget = $this->createLinkTarget('mqtts://' . MqttClientSpy::UNREACHABLE_HOST);

        self::assertFalse($publisher->publish($otherPortTarget, $messages));
        self::assertSame('MQTT broker {host} refused: port {port} is not allowed.', $warnings[0][0]);

        $settings->settings->links->mqttTlsPortsOnly = false;

        self::assertTrue($publisher->publish($otherPortTarget, $messages));
        self::assertSame(8884, $factory->clients[0]->getPort());
        self::assertSame('93.184.216.34', $factory->addresses[0]);
        self::assertSame('home/raven/visited', $factory->clients[0]->published[0]['topic']);
        self::assertFalse($publisher->publish($privateTarget, $messages));
        self::assertFalse($publisher->publish($this->createLinkTarget('mqtts://10.0.0.1'), $messages));
        self::assertFalse($publisher->publish($unreachableTarget, $messages));
        self::assertCount(2, $factory->clients);
        self::assertStringContainsString('Failed to publish', $warnings[3][0]);
        self::assertSame(1, $warnings[3][1]);

        $silentTarget = $this->createLinkTarget('mqtts://' . MqttClientSpy::SILENT_HOST);

        self::assertFalse($publisher->publish($silentTarget, $messages));
        self::assertCount(1, $factory->clients[2]->published);
        self::assertSame('1 event(s) not acknowledged in time.', $warnings[4][2]);
    }
}
