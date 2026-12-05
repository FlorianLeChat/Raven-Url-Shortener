<?php

declare(strict_types=1);

namespace App\Tests\Action;

use App\Tests\TestHelperTrait;
use App\Domain\Entity\LinkWebhook;
use App\Domain\Entity\LinkMqttBroker;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `PATCH` and `PUT /v1/link/{id|slug}`.
 */
final class UpdateLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testPatchLinkWithMissingApiKey(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":401,"message":"The API key is missing. Please provide it in the \"Authorization\" HTTP header."}', $content);
    }

    public function testPatchLinkWithInvalidApiKey(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'TEST'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"The provided API key is invalid. Please check it and try again."}', $content);
    }

    public function testPatchDisabledLink(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d0', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"The specified shortcut link has been disabled by its owner or by an administrator."}', $content);
    }

    public function testPatchReportedLink(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d5', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"The specified shortcut link has been reported by one or more users. This link must be verified by an administrator before it can be reached again."}', $content);
    }

    public function testPatchLinkWithInvalidData(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'url',
            'value' => 'invalid_url'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('INVALID_URL_ERROR', $content);

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'expiresAt',
            'value' => 'not a date'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('INVALID_DATE_ERROR', $this->client->getResponse()->getContent());

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'maxVisits',
            'value' => 'many'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('INVALID_TYPE_ERROR', $this->client->getResponse()->getContent());

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'password',
            'value' => 'short'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            '"password":[{"code":"TOO_SHORT_ERROR","value":"","message":"This value is too short. It should have 8 characters or more."}]',
            $this->client->getResponse()->getContent()
        );
    }

    public function testPatchLinkWithDuplicatedSlug(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'slug',
            'value' => 'test1'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('DUPLICATE_SLUG_ERROR', $content);
    }

    public function testPatchLinkWithValidData(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=',
            'HTTP_X_RVN_API_KEY' => '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'url',
            'value' => 'https://raven.example.com/'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertStringContainsString('"trusted":true', $this->client->getResponse()->getContent());
        self::assertSame(['link.updated', 'link.trusted'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['fields' => ['url']], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);
        self::assertCount(1, self::getUrlChecks('https://raven.example.com/'));

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'maxVisits',
            'value' => '10'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(10, $this->getResponseOptions()['maxVisits']);
        self::assertCount(0, self::getUrlChecks('https://raven.example.com/'));

        $this->patchField('expiresAt', '+1 month');
        $this->patchField('password', 'a long passphrase');

        self::assertTrue($this->getResponseOptions()['passwordProtected']);
        self::assertNotNull($this->getResponseOptions()['expiresAt']);

        foreach (['maxVisits', 'expiresAt', 'password'] as $field) {
            $this->patchField($field, ' ');
        }

        $options = $this->getResponseOptions();

        self::assertNull($options['maxVisits']);
        self::assertNull($options['expiresAt']);
        self::assertFalse($options['passwordProtected']);
    }

    /**
     * Patches a field of the `test1` link with its API key and expects the update to succeed.
     */
    private function patchField(string $field, string $value): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=',
            'HTTP_X_RVN_API_KEY' => '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw='
        ] + self::JSON_HEADERS, content: json_encode(['field' => $field, 'value' => $value], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Requests the container sent to `$url` during the last request, such as the check of a target URL.
     *
     * @return array<int, array{method: string, url: string, options: array<string, mixed>}>
     */
    private static function getUrlChecks(string $url): array
    {
        /** @var HttpClientResponseFactory $factory */
        $factory = self::getContainer()->get(HttpClientResponseFactory::class);

        return array_values(array_filter(
            $factory->requests,
            static fn (array $request): bool => $request['url'] === $url
        ));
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
        self::assertErrorBody('{"code":401,"message":"The API key is missing. Please provide it in the \"Authorization\" HTTP header."}', $content);
    }

    public function testPutLinkWithInvalidApiKey(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'TEST'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"The provided API key is invalid. Please check it and try again."}', $content);
    }

    public function testPutDisabledLink(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d0', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"The specified shortcut link has been disabled by its owner or by an administrator."}', $content);
    }

    public function testPutReportedLink(): void
    {
        $this->client->request('PUT', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d5', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"The specified shortcut link has been reported by one or more users. This link must be verified by an administrator before it can be reached again."}', $content);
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
            ['fields' => ['trusted', 'options.maxVisits', 'options.maxVisitsAction', 'options.password']],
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
}
