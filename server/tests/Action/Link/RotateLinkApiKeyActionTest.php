<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `POST /v1/link/{id|slug}/api-key/rotate`.
 */
final class RotateLinkApiKeyActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testRotateApiKeyWithInvalidApiKey(): void
    {
        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody('{"code":403,"message":"The provided API key is invalid. Please check it and try again."}', $this->client->getResponse()->getContent());
    }

    public function testRotateApiKeyOfLinkWithoutApiKey(): void
    {
        $this->client->request('POST', '/v1/link/test4/api-key/rotate', server: [
            'HTTP_Authorization' => 'Bearer test_admin_api_key'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertErrorBody('{"code":400,"message":"The specified shortcut link has no API key."}', $this->client->getResponse()->getContent());
    }

    public function testRotateApiKeyWithSuccess(): void
    {
        $formerKey = '7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=';

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => sprintf('Bearer %s', $formerKey)
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $newKey = $body['options']['apiKey'];

        self::assertIsString($newKey);
        self::assertNotSame($formerKey, $newKey);
        self::assertSame(self::LINK_WEBHOOK, $body['options']['webhook']['url']);
        self::assertSame(['link.updated'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['fields' => ['options.apiKey']], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => sprintf('Bearer %s', $formerKey)
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => sprintf('Bearer %s', $newKey)
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }
}
