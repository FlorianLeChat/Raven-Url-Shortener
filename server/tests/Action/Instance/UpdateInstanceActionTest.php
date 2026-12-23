<?php

declare(strict_types=1);

namespace App\Tests\Action\Instance;

use App\Tests\TestHelperTrait;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `PATCH /v1/instance`, and of the requests a closed feature refuses.
 *
 * @author Claude
 */
final class UpdateInstanceActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_SERVER = [
        'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
    ] + self::JSON_HEADERS;

    private const array OWNER_SERVER = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Opens or closes features as the administrator.
     *
     * @param array<string, mixed> $features
     *
     * @author Claude
     */
    private function patchInstance(array $features): void
    {
        $this->client->request('PATCH', '/v1/instance', server: self::ADMIN_SERVER, content: json_encode(
            $features,
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Creates a link with the options and the headers given.
     *
     * @param array<string, mixed> $options
     * @param array<string, string> $server
     *
     * @author Claude
     */
    private function createLink(string $url, array $options = [], array $server = self::JSON_HEADERS): void
    {
        $this->client->request('POST', '/v1/link', server: $server, content: json_encode([
            'url' => $url,
            'options' => $options
        ], JSON_THROW_ON_ERROR));
    }

    public function testUpdateInstanceRefused(): void
    {
        $this->client->request('PATCH', '/v1/instance', server: self::JSON_HEADERS, content: '{}');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('PATCH', '/v1/instance', server: self::OWNER_SERVER + self::JSON_HEADERS, content: '{}');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->patchInstance(['webhooks' => 'no']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->patchInstance(['maxLinksPerKey' => 0]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testUpdateInstance(): void
    {
        $this->patchInstance([
            'linkCreation' => false,
            'webhooks' => false,
            'mqtt' => false,
            'mqttTlsPortsOnly' => false,
            'maxLinksPerKey' => 25
        ]);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['linkCreation' => false, 'webhooks' => false, 'mqtt' => false], $body['features']);
        self::assertFalse($body['settings']['mqttTlsPortsOnly']);
        self::assertSame(25, $body['settings']['maxLinksPerKey']);
        self::assertTrue($body['caller']['admin']);
        self::assertNotNull($body['updatedAt']);

        $this->createLink('https://www.google.com/');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody(
            '{"code":403,"message":"The administrator has turned off the creation of short links on this instance.'
            . ' Try again later."}',
            $this->client->getResponse()->getContent()
        );

        $this->createLink('https://' . HttpClientResponseFactory::UNREACHABLE_HOST, [
            'apiManagement' => true,
            'webhookUrl' => 'https://' . HttpClientResponseFactory::NO_ECHO_HOST . '/hook',
            'mqttUrl' => 'mqtts://broker.example.com:1883',
            'mqttTopic' => 'home/raven'
        ], self::ADMIN_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->patchInstance(['linkCreation' => true]);
        $this->createLink('https://www.google.com/', [
            'apiManagement' => true,
            'webhookUrl' => 'https://webhook.example.com/hook'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('turned off the webhooks', $this->client->getResponse()->getContent());

        $this->createLink('https://www.google.com/', [
            'apiManagement' => true,
            'mqttUrl' => 'mqtts://broker.example.com',
            'mqttTopic' => 'home/raven'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('turned off the MQTT brokers', $this->client->getResponse()->getContent());

        $this->createLink('https://www.google.com/', ['apiManagement' => true]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        foreach (['webhook', 'mqtt'] as $destination) {
            $this->client->request('POST', '/v1/link/test1/' . $destination . '/test', server: self::OWNER_SERVER);

            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        }
    }
    public function testUpdateSettings(): void
    {
        $this->patchInstance([
            'rateLimits' => ['enabled' => true, 'readApi' => 0],
            'operatorMqtt' => ['topicPrefix' => 'raven/#'],
            'privateApi' => ['enabled' => true, 'key' => 'short-key']
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('The topic prefix cannot hold the MQTT wildcards # and +.', $content);
        self::assertStringContainsString('"privateApi.key"', $content);

        $this->patchInstance(['smtp' => ['enabled' => true, 'host' => 'smtp.example.com']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->patchInstance(['safeBrowsing' => ['enabled' => true]]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"safeBrowsing.apiKey"', (string) $this->client->getResponse()->getContent());

        $this->client->disableReboot();
        $google = self::getContainer()->get(HttpClientResponseFactory::class);
        $google->safeBrowsingStatus = 400;
        $this->patchInstance(['safeBrowsing' => ['enabled' => true, 'apiKey' => 'refused-key']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('INVALID_KEY_ERROR', (string) $this->client->getResponse()->getContent());

        $google->safeBrowsingStatus = 200;
        $this->patchInstance([
            'frontendUrl' => 'https://short.example.org',
            'privateApi' => [
                'enabled' => false,
                'allowedOrigins' => ['https://app.example.org', 'https://app.example.org'],
                'key' => 'private-api-key-of-at-least-32-characters'
            ],
            'safeBrowsing' => ['enabled' => true, 'apiKey' => 'google-api-key', 'blockWhenUnavailable' => false],
            'rateLimits' => ['enabled' => false, 'readApi' => 120, 'writeApi' => 40, 'webhook' => 0],
            'smtp' => [
                'enabled' => true,
                'host' => 'smtp.example.com',
                'port' => 465,
                'implicitTls' => true,
                'username' => 'raven@example.com',
                'password' => 'smtp-password'
            ],
            'operatorWebhook' => [
                'enabled' => true,
                'url' => 'https://operator.example.com/hook',
                'format' => 'slack',
                'events' => ['link.deleted']
            ],
            'operatorMqtt' => ['enabled' => false, 'host' => 'broker.example.com', 'password' => 'mqtt-password'],
            'analytics' => [
                'enabled' => true,
                'endpoint' => 'https://analytics.example.org',
                'projectId' => 'raven',
                'environment' => 'production',
                'respectDnt' => true
            ]
        ]);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $settings = $body['settings'];

        self::assertSame('https://short.example.org', $settings['frontendUrl']);
        self::assertSame(['https://app.example.org'], $settings['privateApi']['allowedOrigins']);
        self::assertTrue($settings['privateApi']['hasKey']);
        self::assertSame(
            ['enabled' => true, 'hasApiKey' => true, 'blockWhenUnavailable' => false],
            $settings['safeBrowsing']
        );
        self::assertStringNotContainsString('google-api-key', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $settings['rateLimits']['webhook']);
        self::assertTrue($settings['smtp']['hasPassword']);
        self::assertTrue($settings['smtp']['implicitTls']);
        self::assertSame('slack', $settings['operatorWebhook']['format']);
        self::assertSame(['link.deleted'], $settings['operatorWebhook']['events']);
        self::assertTrue($settings['operatorWebhook']['hasSecret']);
        self::assertTrue($settings['operatorMqtt']['hasPassword']);
        self::assertSame('https://analytics.example.org', $body['analytics']['endpoint']);
        self::assertStringNotContainsString('password', (string) $this->client->getResponse()->getContent());

        $this->patchInstance(['smtp' => [
            'enabled' => true,
            'host' => 'smtp.attacker.example',
            'port' => 465,
            'username' => 'raven@example.com'
        ]]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            'Type the password again: the server or the account changed.',
            (string) $this->client->getResponse()->getContent()
        );

        $this->patchInstance(['operatorWebhook' => ['enabled' => true, 'format' => 'telegram']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            'operatorWebhook.format',
            (string) $this->client->getResponse()->getContent()
        );

        $this->patchInstance(['operatorWebhook' => ['enabled' => false, 'secret' => ''], 'smtp' => null]);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertFalse($body['settings']['operatorWebhook']['hasSecret']);
        self::assertTrue($body['settings']['smtp']['hasPassword']);
    }
}
