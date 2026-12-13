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
    }

    public function testUpdateInstance(): void
    {
        $this->patchInstance(['linkCreation' => false, 'webhooks' => false, 'mqtt' => false]);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['linkCreation' => false, 'webhooks' => false, 'mqtt' => false], $body['features']);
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
            'mqttUrl' => 'mqtts://broker.example.com',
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
}
