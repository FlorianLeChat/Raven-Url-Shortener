<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use App\Tests\TestHelperTrait;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Tests\Mock\MqttClientSpy;
use App\Domain\Link\Enum\LinkEvent;
use PhpMqtt\Client\ConnectionSettings;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Enum\WebhookFormat;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Tests\Mock\MessengerWorkerRunner;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Infrastructure\Messaging\MqttTarget;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Infrastructure\Messaging\WebhookTarget;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Infrastructure\Messaging\LinkEventMessage;
use App\Infrastructure\Messaging\DeliverLinkEvent;
use App\Infrastructure\Messaging\MqttClientFactory;
use App\Infrastructure\Messaging\PublishLinkEvents;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Domain\Link\Exception\DestinationRateLimited;
use App\Infrastructure\Messaging\LinkDestinationGuard;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Infrastructure\Messaging\LinkEventDeliveryHandler;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Tests of LinkEventDeliveryHandler through the `async` queue of the test environment: the retries of a failed
 *  delivery, the failures counted against the destinations of a link, the success that clears them, the current
 *  destination each attempt goes to, and the delivery time each destination of a link gets a minute.
 */
final class LinkEventDeliveryHandlerTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Endpoint of a copy of a destination older than the destination saved in the database.
     */
    private const string STALE_URL = 'https://stale.example.com/hook';

    public function testDeliverWithRetries(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);
        $webhook = $link->apiKey->webhook;
        $broker = $link->apiKey->mqttBroker;
        $webhook->url = 'https://' . HttpClientResponseFactory::NOT_FOUND_HOST . '/hook';
        $broker->url = 'mqtts://' . MqttClientSpy::UNREACHABLE_HOST;
        $entityManager->flush();

        $message = LinkEventMessage::create(LinkEvent::Visited, $link, 'test', '1.4.0');

        /** @var MessageBusInterface $bus */
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $bus->dispatch(new DeliverLinkEvent(WebhookTarget::fromWebhook($webhook), $message));
        $bus->dispatch(new PublishLinkEvents(MqttTarget::fromBroker($broker), [$message]));
        $bus->dispatch(new DeliverLinkEvent(null, $message));
        $bus->dispatch(new PublishLinkEvents(null, [$message]));

        /** @var MessageCountAwareInterface $failedQueue */
        $failedQueue = self::getContainer()->get('messenger.transport.failed');
        $failedCount = $failedQueue->getMessageCount();

        /** @var MessengerWorkerRunner $runner */
        $runner = self::getContainer()->get(MessengerWorkerRunner::class);
        $runner->consume();

        self::assertSame($failedCount + 2, $failedQueue->getMessageCount());

        /** @var MqttClientSpyFactory $mqttClients */
        $mqttClients = self::getContainer()->get(MqttClientFactory::class);
        $unreachableClients = array_filter(
            $mqttClients->clients,
            static fn (MqttClientSpy $client): bool => $client->getHost() === MqttClientSpy::UNREACHABLE_HOST
        );

        $operatorRequests = self::getWebhookRequests(self::OPERATOR_WEBHOOK);
        $operatorHeaders = implode("\n", $operatorRequests[0]['headers']);

        $attempts = array_map(
            static fn (array $request): string => implode("\n", $request['headers']),
            self::getWebhookRequests($webhook->url)
        );

        self::assertCount(LinkEventDeliveryHandler::MAX_RETRIES + 1, $attempts);
        self::assertStringContainsString('X-RVN-Delivery-Attempt: 1', $attempts[0]);
        self::assertStringContainsString('X-RVN-Delivery-Attempt: 4', $attempts[3]);
        self::assertCount(LinkEventDeliveryHandler::MAX_RETRIES + 1, $unreachableClients);
        self::assertCount(1, $operatorRequests);
        self::assertStringContainsString('X-RVN-Signature', $operatorHeaders);
        self::assertStringContainsString('X-RVN-Environment: test', $operatorHeaders);
        self::assertCount(1, self::getMqttTopics());

        $entityManager->clear();

        $webhook = $entityManager->getRepository(LinkWebhook::class)->findAll()[0];

        self::assertSame(1, $webhook->failures);
        self::assertSame(1, $entityManager->getRepository(LinkMqttBroker::class)->findAll()[0]->failures);

        $webhook->url = self::LINK_WEBHOOK;
        $entityManager->flush();

        $bus->dispatch(new DeliverLinkEvent(new WebhookTarget(self::STALE_URL, '', $webhook->id), $message));
        $runner->consume();
        $entityManager->clear();

        self::assertCount(1, self::getWebhookRequests(self::LINK_WEBHOOK));
        self::assertSame([], self::getWebhookRequests(self::STALE_URL));
        self::assertSame(0, $entityManager->getRepository(LinkWebhook::class)->findAll()[0]->failures);
    }

    public function testDeliverToCurrentDestination(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);
        $webhook = $link->apiKey->webhook;
        $broker = $link->apiKey->mqttBroker;
        $message = LinkEventMessage::create(LinkEvent::Visited, $link, 'test', '1.4.0');

        $deletedBroker = new LinkMqttBroker();
        $deletedBroker->url = 'mqtts://deleted.example.com';
        $deletedBroker->topic = 'deleted';

        $staleBroker = new MqttTarget(
            'stale.example.com',
            8883,
            new ConnectionSettings(),
            'stale',
            1,
            false,
            $broker->id
        );

        /** @var MessageBusInterface $bus */
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $bus->dispatch(new DeliverLinkEvent(new WebhookTarget(self::STALE_URL, '', Uuid::v7()), $message));
        $bus->dispatch(new PublishLinkEvents(MqttTarget::fromBroker($deletedBroker), [$message]));
        $bus->dispatch(new PublishLinkEvents($staleBroker, [$message]));

        /** @var MessengerWorkerRunner $runner */
        $runner = self::getContainer()->get(MessengerWorkerRunner::class);
        $runner->consume();

        self::assertCount(1, self::getWebhookRequests(self::STALE_URL));
        self::assertSame(['deleted/visited'], self::getMqttTopics('deleted.example.com'));
        self::assertSame([], self::getMqttTopics('stale.example.com'));
        self::assertCount(1, self::getMqttTopics(self::LINK_BROKER));

        $webhook = $entityManager->find(LinkWebhook::class, $webhook->id);
        $broker = $entityManager->find(LinkMqttBroker::class, $broker->id);
        $webhook->failures = LinkWebhook::MAX_FAILURES;
        $broker->events = [];
        $entityManager->flush();

        $bus->dispatch(new DeliverLinkEvent(WebhookTarget::fromWebhook($webhook), $message));
        $bus->dispatch(new PublishLinkEvents(MqttTarget::fromBroker($broker), [$message]));
        $runner->consume();

        self::assertSame([], self::getWebhookRequests(self::LINK_WEBHOOK));
        self::assertCount(1, self::getMqttTopics(self::LINK_BROKER));

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->operatorWebhook->format = WebhookFormat::Slack;
        });

        $bus->dispatch(new DeliverLinkEvent(null, $message));
        $runner->consume();

        $operatorRequest = self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0];

        self::assertSame('Short link visited', $operatorRequest['body']['text']);
        self::assertStringNotContainsString('X-RVN-Signature', implode("\n", $operatorRequest['headers']));

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->operatorWebhook->enabled = false;
            $settings->operatorMqtt->enabled = false;
        });

        $bus->dispatch(new DeliverLinkEvent(null, $message));
        $bus->dispatch(new PublishLinkEvents(null, [$message]));
        $runner->consume();

        self::assertCount(1, self::getWebhookRequests(self::OPERATOR_WEBHOOK));
        self::assertSame([], self::getMqttTopics(self::OPERATOR_BROKER));
    }

    public function testDiscordLimit(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->rateLimits->webhook = 0;
        });

        /** @var LinkDestinationGuard $guard */
        $guard = self::getContainer()->get(LinkDestinationGuard::class);
        $url = 'https://discord.com/api/webhooks/1/' . bin2hex(random_bytes(8));

        for ($event = 0; $event < 30; ++$event) {
            $webhookId = Uuid::v7();
            $target = new WebhookTarget($url . '?thread_id=' . $event, '', $webhookId, 0, WebhookFormat::Discord);
            $guard->consumeWebhook($target);
        }

        $genericId = Uuid::v7();
        $guard->consumeWebhook(new WebhookTarget($url, '', $genericId));

        $this->expectException(DestinationRateLimited::class);

        $guard->consumeWebhook(new WebhookTarget($url, '', $genericId, 0, WebhookFormat::Discord));
    }

    public function testEndpointLimit(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->rateLimits->webhook = 2;
        });

        /** @var LinkDestinationGuard $guard */
        $guard = self::getContainer()->get(LinkDestinationGuard::class);
        $guard->consumeWebhook(new WebhookTarget('https://ntfy.sh/topic', '', Uuid::v7()));
        $guard->consumeWebhook(new WebhookTarget('https://NTFY.sh:443/t%6Fpic/?priority=5', '', Uuid::v7()));
        $guard->consumeWebhook(new WebhookTarget('https://ntfy.sh/other', '', Uuid::v7()));

        $this->expectException(DestinationRateLimited::class);

        $guard->consumeWebhook(new WebhookTarget('https://ntfy.sh/topic', '', Uuid::v7()));
    }

    public function testDeliveryTimeBudget(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);
        $webhook = $link->apiKey->webhook;
        $broker = $link->apiKey->mqttBroker;

        /** @var LinkDestinationGuard $guard */
        $guard = self::getContainer()->get(LinkDestinationGuard::class);

        foreach ([$webhook->id, $broker->id, $broker->id] as $destinationId) {
            $guard->spendDeliveryTime($destinationId, 6000.5);
        }

        self::assertTrue($guard->hasDeliveryTime($webhook->id));
        self::assertFalse($guard->hasDeliveryTime($broker->id));

        $guard->spendDeliveryTime($webhook->id, 6000);
        $guard->spendDeliveryTime($webhook->id, 1);

        $message = LinkEventMessage::create(LinkEvent::Visited, $link, 'test', '1.4.0');

        /** @var MessageBusInterface $bus */
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $bus->dispatch(new DeliverLinkEvent(WebhookTarget::fromWebhook($webhook), $message));
        $bus->dispatch(new PublishLinkEvents(MqttTarget::fromBroker($broker), [$message]));

        self::getContainer()->get(MessengerWorkerRunner::class)->consume();

        self::assertSame([], self::getWebhookRequests(self::LINK_WEBHOOK));
        self::assertSame([], self::getMqttTopics(self::LINK_BROKER));
    }

    public function testOperatorDeliveryTimeBudget(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $link = self::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Link::class)
            ->findOneBy(['slug' => 'test1']);
        $message = LinkEventMessage::create(LinkEvent::Visited, $link, 'test', '1.4.0');

        /** @var LinkDestinationGuard $guard */
        $guard = self::getContainer()->get(LinkDestinationGuard::class);
        $guard->spendDeliveryTime(LinkEventDeliveryHandler::OPERATOR_WEBHOOK, 9_999);

        /** @var MessageBusInterface $bus */
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $runner = self::getContainer()->get(MessengerWorkerRunner::class);
        $bus->dispatch(new DeliverLinkEvent(null, $message));
        $runner->consume();

        self::assertCount(1, self::getWebhookRequests(self::OPERATOR_WEBHOOK));
        self::assertTrue($guard->hasDeliveryTime(LinkEventDeliveryHandler::OPERATOR_WEBHOOK));

        $failingUrl = 'https://' . HttpClientResponseFactory::NOT_FOUND_HOST . '/operator';

        self::changeSettings(static function (InstanceSettings $settings) use ($failingUrl): void {
            $settings->operatorWebhook->url = $failingUrl;
        });

        $bus->dispatch(new DeliverLinkEvent(null, $message));
        $bus->dispatch(new PublishLinkEvents(null, [$message]));
        $runner->consume();

        self::assertCount(1, self::getWebhookRequests($failingUrl));
        self::assertFalse($guard->hasDeliveryTime(LinkEventDeliveryHandler::OPERATOR_WEBHOOK));
        self::assertCount(1, self::getMqttTopics());
    }
}
