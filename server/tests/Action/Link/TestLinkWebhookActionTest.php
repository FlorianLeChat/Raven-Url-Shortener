<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Messaging\LinkDestinationGuard;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/webhook/test`.
 */
final class TestLinkWebhookActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array OWNER_SERVER = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Writes the URL and the failures of the webhook of `test1` in the database.
     */
    private function setWebhook(string $url, int $failures): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $webhook = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey->webhook;
        $webhook->url = $url;
        $webhook->failures = $failures;
        $entityManager->flush();
    }

    /**
     * Decodes the last response.
     *
     * @return array<string, mixed>
     */
    private function getResponseContent(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testWebhookOfLinkWithoutWebhook(): void
    {
        $this->client->request('POST', '/v1/link/test4/webhook/test', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertErrorBody(
            '{"code":400,"message":"This short link has no webhook."}',
            $this->client->getResponse()->getContent()
        );
    }

    public function testWebhookDelivered(): void
    {
        $this->setWebhook(self::LINK_WEBHOOK, 10);

        $this->client->request('POST', '/v1/link/test1/webhook/test', server: self::OWNER_SERVER);

        self::assertResponseIsSuccessful();

        $content = $this->getResponseContent();

        self::assertTrue($content['delivered']);
        self::assertSame(200, $content['statusCode']);
        self::assertTrue($content['webhook']['enabled']);
        self::assertSame(['link.ping'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame([], self::getWebhookEvents(self::OPERATOR_WEBHOOK));
    }

    public function testWebhookUnreachable(): void
    {
        $this->setWebhook('https://' . HttpClientResponseFactory::UNREACHABLE_HOST . '/hook', 10);

        $this->client->request('POST', '/v1/link/test1/webhook/test', server: self::OWNER_SERVER);

        self::assertResponseIsSuccessful();

        $content = $this->getResponseContent();

        self::assertFalse($content['delivered']);
        self::assertNull($content['statusCode']);
        self::assertFalse($content['webhook']['enabled']);
    }

    public function testTooManyTestsPerClient(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->checksPerClient = 1;
        });

        $adminServer = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

        foreach (['webhook' => self::OWNER_SERVER, 'mqtt' => $adminServer] as $destination => $server) {
            $this->client->request('POST', sprintf('/v1/link/test1/%s/test', $destination), server: $server);

            self::assertResponseIsSuccessful();
        }

        foreach (['webhook', 'mqtt'] as $destination) {
            $this->client->request('POST', sprintf('/v1/link/test1/%s/test', $destination), server: self::OWNER_SERVER);

            self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
            self::assertStringContainsString(
                'Your network has sent too many webhooks or MQTT brokers to check today.',
                (string) $this->client->getResponse()->getContent()
            );
        }
    }

    public function testDeliveryTimeSpent(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $apiKey = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey;

        /** @var LinkDestinationGuard $guard */
        $guard = self::getContainer()->get(LinkDestinationGuard::class);

        foreach ([$apiKey->webhook->id, $apiKey->mqttBroker->id] as $destinationId) {
            $guard->spendDeliveryTime($destinationId, 9999);
            $guard->spendDeliveryTime($destinationId, 1);
        }

        foreach (['webhook', 'mqtt'] as $destination) {
            $this->client->request('POST', sprintf('/v1/link/test1/%s/test', $destination), server: self::OWNER_SERVER);

            self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
            self::assertResponseHasHeader('Retry-After');
        }

        self::assertSame([], self::getWebhookEvents(self::LINK_WEBHOOK));
    }

    public function testWebhookRateLimited(): void
    {
        for ($ping = 0; $ping < 5; $ping++) {
            $this->client->request('POST', '/v1/link/test1/webhook/test', server: self::OWNER_SERVER);

            self::assertResponseIsSuccessful();
        }

        $this->client->request('POST', '/v1/link/test1/webhook/test', server: self::OWNER_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
        self::assertResponseNotHasHeader('X-RVN-RateLimit-Limit');
        self::assertStringContainsString(
            'has used its events or its delivery time for this minute.',
            (string) $this->client->getResponse()->getContent()
        );
    }
}
