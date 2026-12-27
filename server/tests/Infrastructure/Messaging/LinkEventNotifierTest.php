<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Infrastructure\Deployment;
use App\Domain\Link\Enum\LinkEvent;
use App\Tests\Mock\DnsRecordResolver;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Infrastructure\ShortLinkAddress;
use Symfony\Component\Messenger\Envelope;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Infrastructure\Messaging\MqttPublisher;
use App\Infrastructure\Messaging\WebhookSender;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Infrastructure\Messaging\DeliverLinkEvent;
use App\Infrastructure\Security\PublicHostChecker;
use App\Infrastructure\Messaging\LinkEventNotifier;
use App\Infrastructure\Messaging\PublishLinkEvents;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\Messaging\WebhookNoticeWriter;
use App\Infrastructure\Messaging\LinkDestinationGuard;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Messaging\WebhookPayloadFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use App\Infrastructure\Persistence\LinkEventFailureCounter;

/**
 * Tests of LinkEventNotifier on the fixtures: the events the operator narrowed its destinations to,
 *  the limit of the destinations of a link and the messages handed to Messenger, and the destinations of
 *  the links closed for the instance.
 */
final class LinkEventNotifierTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * @var object[] Messages the notifier handed to Messenger, in order.
     */
    private array $dispatched = [];

    /**
     * Creates a notifier whose destinations of a link receive one event a minute, and whose messages are kept
     *  in `$dispatched` instead of being queued.
     *
     * The webhook and the MQTT broker of the operator, set by the fixtures, are turned on or off and narrowed to
     *  the given events in the settings of the instance.
     *
     * @param string[] $operatorEvents
     * @param string[] $mqttEvents
     */
    private function createNotifier(
        bool $hasOperator,
        array $operatorEvents,
        array $mqttEvents,
        LoggerInterface $logger
    ): LinkEventNotifier {
        $change = static function (InstanceSettings $settings) use ($hasOperator, $operatorEvents, $mqttEvents): void {
            $settings->operatorWebhook->enabled = $hasOperator;
            $settings->operatorWebhook->events = $operatorEvents;
            $settings->operatorMqtt->enabled = $hasOperator;
            $settings->operatorMqtt->events = $mqttEvents;
        };

        self::changeSettings($change);

        $httpClient = new MockHttpClient(new HttpClientResponseFactory());
        $hostChecker = new PublicHostChecker(new DnsRecordResolver());
        $limiter = new RateLimiterFactory(
            ['id' => 'link_webhook', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'],
            new InMemoryStorage()
        );

        /** @var TranslatorInterface $translator */
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $payloadFactory = new WebhookPayloadFactory(
            new WebhookNoticeWriter($translator, new ShortLinkAddress(self::getInstanceSettings()))
        );

        /** @var LinkEventFailureCounter $failureCounter */
        $failureCounter = self::getContainer()->get(LinkEventFailureCounter::class);

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        return new LinkEventNotifier(
            new Deployment('test', '1.4.0'),
            $logger,
            new MqttPublisher($logger, new MqttClientSpyFactory(), $hostChecker, self::getInstanceSettings()),
            new WebhookSender($logger, $httpClient, $httpClient, $payloadFactory),
            new LinkDestinationGuard($limiter, $limiter, $limiter, $failureCounter, self::getInstanceSettings()),
            $bus
        );
    }

    /**
     * Storage of the settings of the instance, on the test database.
     *
     * @author Claude
     */
    private static function getInstanceSettings(): InstanceSettingsRepository
    {
        /** @var InstanceSettingsRepository $repository */
        $repository = self::getContainer()->get(InstanceSettingsRepository::class);

        return $repository;
    }

    public function testDispatchQueuedEvents(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('warning')->with(self::stringContains('rate limited'));

        $notifier = $this->createNotifier(true, ['link.deleted'], ['link.visited'], $logger);
        $notifier->notify(LinkEvent::Visited, $link);
        $notifier->notify(LinkEvent::Visited, $link);
        $notifier->notify(LinkEvent::Deleted, $link);
        $notifier->dispatchQueuedEvents();
        $notifier->dispatchQueuedEvents();

        /** @var DeliverLinkEvent[] $deliveries */
        $deliveries = array_values(array_filter(
            $this->dispatched,
            static fn (object $message): bool => $message instanceof DeliverLinkEvent
        ));

        /** @var PublishLinkEvents[] $publications */
        $publications = array_values(array_filter(
            $this->dispatched,
            static fn (object $message): bool => $message instanceof PublishLinkEvents
        ));

        self::assertCount(4, $this->dispatched);
        self::assertSame(self::LINK_WEBHOOK, $deliveries[0]->target?->url);
        self::assertSame(LinkEvent::Visited, $deliveries[0]->message->event);
        self::assertNull($deliveries[1]->target);
        self::assertStringContainsString(
            '"environment":"test","version":"1.4.0","event":"link.deleted"',
            $deliveries[1]->message->toJson()
        );
        self::assertNull($publications[0]->target);
        self::assertCount(2, $publications[0]->messages);
        self::assertSame(self::LINK_BROKER, $publications[1]->target?->host);
        self::assertCount(1, $publications[1]->messages);

        $silentNotifier = $this->createNotifier(false, [], [], $logger);
        $unmanagedLink = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test4']);

        $silentNotifier->notify(LinkEvent::Visited, $unmanagedLink);
        $silentNotifier->dispatchQueuedEvents();

        self::assertCount(4, $this->dispatched);

        $settings = self::getInstanceSettings()->get();
        $settings->webhooks = false;
        $settings->mqtt = false;
        self::getInstanceSettings()->save($settings);

        $closedNotifier = $this->createNotifier(true, [], [], $logger);
        $closedNotifier->notify(LinkEvent::Visited, $link);
        $closedNotifier->dispatchQueuedEvents();

        $operatorMessages = array_slice($this->dispatched, 4);

        self::assertCount(2, $operatorMessages);
        self::assertInstanceOf(DeliverLinkEvent::class, $operatorMessages[0]);
        self::assertNull($operatorMessages[0]->target);
        self::assertInstanceOf(PublishLinkEvents::class, $operatorMessages[1]);
        self::assertNull($operatorMessages[1]->target);
    }
}
