<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\LinkWebhook;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `PUT /v1/link/{id|slug}`.
 *
 * @author Florian Trayon
 */
final class ReplaceLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Reads the options of the link in the last response.
     *
     * @return array<string, mixed>
     */
    private function getResponseOptions(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['options'];
    }

    public function testPutLinkWithMissingApiKey(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":401,"message":"The key is missing. Send it in the \"Authorization\" HTTP header."}', $content);
    }

    public function testPutLinkWithInvalidApiKey(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'TEST'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This key is not valid. Check it and try again."}', $content);
    }

    public function testPutDisabledLink(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d0', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This short link was disabled by its owner or by an administrator."}', $content);
    }

    public function testPutReportedLink(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d5', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This short link was reported and is waiting for an administrator to review it. It cannot be reached until then."}', $content);
    }

    public function testPutLinkWithInvalidData(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', [
            'url' => 'invalid_url'
        ], server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('INVALID_URL_ERROR', $content);

        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', [
            'url' => 'https://raven.example.org/shortener'
        ], server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_I_AM_A_TEAPOT);
    }

    public function testPutLinkWithDuplicatedSlug(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', [
            'slug' => 'test2'
        ], server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('DUPLICATE_SLUG_ERROR', $content);
    }

    public function testPutLinkWithValidData(): void
    {
        $server = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        $this->client->request('PUT', '/v1/link/test1', ['options' => [
            'password' => 'secret123',
            'maxVisits' => '3',
            'maxVisitsAction' => 'delete'
        ]], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(
            ['fields' => ['options.maxVisits', 'options.maxVisitsAction', 'options.password']],
            self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']
        );

        $this->client->request('PUT', '/v1/link/test1', ['url' => 'https://www.google.com/'], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $options = $this->getResponseOptions();

        self::assertTrue($options['passwordProtected']);
        self::assertSame(3, $options['maxVisits']);
        self::assertSame('delete', $options['maxVisitsAction']);

        $this->client->request('PUT', '/v1/link/test1', ['options' => ['maxVisits' => '']], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertNull($this->getResponseOptions()['maxVisits']);

        $this->client->request('GET', '/v1/link/test1', server: ['HTTP_Authorization' => 'Password secret123']);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testPutLinkWithoutApiManagement(): void
    {
        $server = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        $this->client->request('PUT', '/v1/link/test1', ['options' => ['apiManagement' => 'false']], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(0, $this->countWebhooks());
        self::assertSame(0, $this->countBrokers());

        $this->client->request('PUT', '/v1/link/test1', server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testPutLinkWithWebhook(): void
    {
        $server = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        $this->client->request('PUT', '/v1/link/test1', content: json_encode([
            'options' => ['webhookEvents' => ['link.deleted']]
        ], JSON_THROW_ON_ERROR), server: $server + self::JSON_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['link.deleted'], $this->getResponseOptions()['webhook']['events']);
        self::assertNull($this->getResponseOptions()['webhook']['secret']);
        self::assertSame([], self::getWebhookEvents(self::LINK_WEBHOOK));

        $this->client->request('PUT', '/v1/link/test1', [
            'options' => ['webhookUrl' => 'https://webhook.example.com/moved']
        ], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertNotNull($this->getResponseOptions()['webhook']['secret']);
        self::assertSame(
            ['fields' => ['options.webhook']],
            self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0]['body']['data']
        );

        $this->client->request('PUT', '/v1/link/test1', ['options' => ['webhookFormat' => 'discord']], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('WEBHOOK_FORMAT_ERROR', $this->client->getResponse()->getContent());

        $discordUrl = 'https://' . HttpClientResponseFactory::DISCORD_HOST . '/api/webhooks/1/abc';

        $this->client->request('PUT', '/v1/link/test1', [
            'options' => ['webhookUrl' => $discordUrl, 'webhookFormat' => 'discord']
        ], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertNull($this->getResponseOptions()['webhook']['secret']);

        $this->client->request('PUT', '/v1/link/test1', [
            'options' => ['webhookUrl' => 'https://webhook.example.com/back', 'webhookFormat' => '']
        ], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('generic', $this->getResponseOptions()['webhook']['format']);
        self::assertNotNull($this->getResponseOptions()['webhook']['secret']);

        $this->client->request('PUT', '/v1/link/test1', ['options' => ['webhookUrl' => '']], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertNull($this->getResponseOptions()['webhook']);
        self::assertSame(0, $this->countWebhooks());
    }

    public function testPutLinkWithMqttBroker(): void
    {
        $server = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        $this->client->request('PUT', '/v1/link/test1', content: json_encode([
            'options' => ['mqttEvents' => ['link.deleted']]
        ], JSON_THROW_ON_ERROR), server: $server + self::JSON_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['link.deleted'], $this->getResponseOptions()['mqtt']['events']);
        self::assertSame([], self::getMqttTopics(self::LINK_BROKER));

        $this->client->request('PUT', '/v1/link/test1', [
            'options' => ['mqttUsername' => '', 'mqttPassword' => 'new-password']
        ], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertNull($this->getResponseOptions()['mqtt']['username']);
        self::assertSame(['raven/test1/ping'], self::getMqttTopics(self::LINK_BROKER));
        self::assertContains(
            'options.mqtt',
            self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0]['body']['data']['fields']
        );

        $this->client->request('PUT', '/v1/link/test1', ['options' => ['mqttUrl' => '']], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertNull($this->getResponseOptions()['mqtt']);
        self::assertSame(0, $this->countBrokers());

        $this->client->request('PUT', '/v1/link/test1', [
            'options' => ['mqttUrl' => 'mqtts://other-broker.example.com', 'mqttTopic' => 'other']
        ], server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('other', $this->getResponseOptions()['mqtt']['topic']);
    }

    /**
     * Counts the MQTT brokers left in the database.
     */
    private function countBrokers(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(LinkMqttBroker::class)->count();
    }

    /**
     * Counts the webhooks left in the database.
     */
    private function countWebhooks(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(LinkWebhook::class)->count();
    }

    public function testReplaceLinkCountsOneLinkForEachRequest(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->perClient = 2;
        });

        $headers = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        for ($refusal = 1; $refusal <= 2; $refusal++) {
            $this->client->jsonRequest('PUT', '/v1/link/test1', [
                'options' => ['webhookUrl' => sprintf('https://%s/', HttpClientResponseFactory::NO_ECHO_HOST)]
            ], $headers);
            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        }

        $this->client->jsonRequest('PUT', '/v1/link/test1', [
            'url' => 'https://www.example.org/moved',
            'slug' => 'renamed-once'
        ], $headers);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('PUT', '/v1/link/renamed-once', ['options' => ['maxVisits' => 50]], $headers);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('PUT', '/v1/link/renamed-once', ['slug' => 'renamed-again'], $headers);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $this->client->request('POST', '/v1/link/renamed-once/api-key/rotate', server: $headers);
        self::assertResponseIsSuccessful();
    }
}
