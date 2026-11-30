<?php

namespace App\Tests\Action;

use App\Domain\Entity\Link;
use App\Tests\TestHelperTrait;
use App\Tests\Mock\MqttClientSpy;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `POST /v1/link/{id|slug}/webhook/test` and `POST /v1/link/{id|slug}/mqtt/test`.
 */
final class TestLinkDestinationActionTest extends WebTestCase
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
            'HTTP_Authorization' => 'Bearer test_admin_api_key'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertJsonStringEqualsJsonString(
            '{"code":400,"message":"The specified shortcut link has no webhook."}',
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

    public function testWebhookRateLimited(): void
    {
        for ($ping = 0; $ping < 5; $ping++) {
            $this->client->request('POST', '/v1/link/test1/webhook/test', server: self::OWNER_SERVER);

            self::assertResponseIsSuccessful();
        }

        $this->client->request('POST', '/v1/link/test1/webhook/test', server: self::OWNER_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
    }

    /**
     * Writes the URL and the failures of the MQTT broker of `test1` in the database.
     */
    private function setBroker(string $url, int $failures): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $broker = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey->mqttBroker;
        $broker->url = $url;
        $broker->failures = $failures;
        $entityManager->flush();
    }

    public function testMqttOfLinkWithoutBroker(): void
    {
        $this->client->request('POST', '/v1/link/test4/mqtt/test', server: [
            'HTTP_Authorization' => 'Bearer test_admin_api_key'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertJsonStringEqualsJsonString(
            '{"code":400,"message":"The specified shortcut link has no MQTT broker."}',
            $this->client->getResponse()->getContent()
        );
    }

    public function testMqttDelivered(): void
    {
        $this->setBroker('mqtts://' . self::LINK_BROKER, 10);

        $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);

        self::assertResponseIsSuccessful();

        $content = $this->getResponseContent();

        self::assertTrue($content['delivered']);
        self::assertTrue($content['mqtt']['enabled']);
        self::assertArrayNotHasKey('password', $content['mqtt']);
        self::assertSame(['raven/test1/ping'], self::getMqttTopics(self::LINK_BROKER));
    }

    public function testMqttUnreachable(): void
    {
        $this->setBroker('mqtts://' . MqttClientSpy::UNREACHABLE_HOST, 10);

        $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);

        self::assertResponseIsSuccessful();
        self::assertFalse($this->getResponseContent()['delivered']);
        self::assertFalse($this->getResponseContent()['mqtt']['enabled']);

        for ($ping = 0; $ping < 4; $ping++) {
            $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);
        }

        $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }
}
