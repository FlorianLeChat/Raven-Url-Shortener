<?php

namespace App\Tests\Infrastructure\Notifier;

use App\Domain\Entity\Link;
use Psr\Log\LoggerInterface;
use App\Tests\TestHelperTrait;
use App\Domain\Enum\LinkEvent;
use App\Tests\Mock\MqttClientSpy;
use App\Domain\Entity\LinkWebhook;
use App\Domain\Entity\LinkMqttBroker;
use App\Tests\Mock\DnsRecordResolver;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Infrastructure\Notifier\MqttTarget;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Infrastructure\Notifier\MqttPublisher;
use App\Infrastructure\Notifier\WebhookSender;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Infrastructure\Notifier\LinkEventNotifier;
use App\Infrastructure\Security\PublicHostChecker;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use App\Infrastructure\Notifier\LinkDestinationGuard;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Infrastructure\Repository\LinkEventFailureCounter;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of LinkEventNotifier on the fixtures: the events the operator narrowed its destinations to,
 *  the limit of the destinations of a link and the failures counted against them.
 */
final class LinkEventNotifierTest extends KernelTestCase
{
    use TestHelperTrait;

    private HttpClientResponseFactory $responses;

    private MqttClientSpyFactory $mqttClients;

    /**
     * Creates a notifier whose destinations of a link receive one event a minute.
     *
     * @param string[] $operatorEvents
     * @param string[] $mqttEvents
     */
    private function createNotifier(
        string $operatorUrl,
        array $operatorEvents,
        array $mqttEvents,
        bool $isMqttEnabled,
        LoggerInterface $logger
    ): LinkEventNotifier {
        $httpClient = new MockHttpClient($this->responses);
        $operatorTarget = MqttTarget::forOperator('operator.example.com', 1883, '', '', false, '', 'raven', 0, false);
        $hostChecker = new PublicHostChecker(new DnsRecordResolver());
        $limiter = new RateLimiterFactory(
            ['id' => 'link_webhook', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'],
            new InMemoryStorage()
        );

        /** @var LinkEventFailureCounter $failureCounter */
        $failureCounter = self::getContainer()->get(LinkEventFailureCounter::class);

        return new LinkEventNotifier(
            $operatorUrl !== '',
            $operatorUrl,
            '',
            $operatorEvents,
            $mqttEvents,
            $logger,
            new MqttPublisher($isMqttEnabled, $operatorTarget, $logger, $this->mqttClients, $hostChecker),
            new WebhookSender($logger, $httpClient, $httpClient),
            new LinkDestinationGuard(1, $limiter, $failureCounter)
        );
    }

    public function testSendQueuedEvents(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $this->responses = new HttpClientResponseFactory();
        $this->mqttClients = new MqttClientSpyFactory();

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);
        $link->apiKey->webhook->url = 'https://' . HttpClientResponseFactory::NOT_FOUND_HOST . '/hook';
        $link->apiKey->mqttBroker->url = 'mqtts://' . MqttClientSpy::UNREACHABLE_HOST;
        $entityManager->flush();

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(3))->method('warning');
        $logger->expects($this->once())->method('error');

        $notifier = $this->createNotifier(self::OPERATOR_WEBHOOK, ['link.deleted'], ['link.visited'], true, $logger);
        $notifier->notify(LinkEvent::Visited, $link);
        $notifier->notify(LinkEvent::Visited, $link);
        $notifier->notify(LinkEvent::Deleted, $link);
        $notifier->sendQueuedEvents();

        $operatorRequests = array_values(array_filter(
            $this->responses->requests,
            static fn (array $request): bool => $request['url'] === self::OPERATOR_WEBHOOK
        ));

        $operatorHeaders = implode("\n", $operatorRequests[0]['options']['headers']);

        self::assertCount(2, $this->responses->requests);
        self::assertCount(1, $operatorRequests);
        self::assertStringNotContainsString('X-RVN-Signature', $operatorHeaders);
        self::assertCount(2, $this->mqttClients->getTopics('operator.example.com'));
        self::assertSame([], $this->mqttClients->getTopics(MqttClientSpy::UNREACHABLE_HOST));

        $entityManager->clear();

        self::assertSame(1, $entityManager->getRepository(LinkWebhook::class)->findAll()[0]->failures);
        self::assertSame(1, $entityManager->getRepository(LinkMqttBroker::class)->findAll()[0]->failures);

        $silentNotifier = $this->createNotifier('', [], [], false, $logger);
        $unmanagedLink = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test4']);

        $silentNotifier->notify(LinkEvent::Visited, $unmanagedLink);
        $silentNotifier->sendQueuedEvents();

        self::assertCount(2, $this->responses->requests);
        self::assertCount(2, $this->mqttClients->clients);
    }
}
