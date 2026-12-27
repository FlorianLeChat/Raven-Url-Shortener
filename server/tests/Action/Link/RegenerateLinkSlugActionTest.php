<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `POST /v1/link/{id|slug}/slug/regenerate`.
 */
final class RegenerateLinkSlugActionTest extends WebTestCase
{
    use TestHelperTrait;

    /**
     * Shape of a random slug: eight letters and digits.
     */
    private const string RANDOM_SLUG_PATTERN = '/^[0-9a-zA-Z]{8}$/';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testRegenerateSlugWithMissingApiKey(): void
    {
        $this->client->request('POST', '/v1/link/test1/slug/regenerate');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertErrorBody('{"code":401,"message":"The key is missing. Send it in the \"Authorization\" HTTP header."}', $this->client->getResponse()->getContent());
    }

    public function testRegenerateSlugWithSuccess(): void
    {
        $this->client->request('POST', '/v1/link/test1/slug/regenerate', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', $body['id']);
        self::assertMatchesRegularExpression(self::RANDOM_SLUG_PATTERN, $body['slug']);
        self::assertNull($body['options']['apiKey']);
        self::assertNotNull($body['updatedAt']);
        self::assertSame(['link.updated'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['fields' => ['slug']], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);

        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('GET', sprintf('/v1/link/%s', $body['slug']));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $this->client->request('POST', '/v1/slug', ['slug' => 'test1']);

        self::assertSame('{"available":false}', $this->client->getResponse()->getContent());
    }

    public function testRegenerateSlugPastTheLimitOfTheDay(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->perClient = 1;
        });

        $url = '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9/slug/regenerate';
        $headers = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        $this->client->request('POST', $url, server: $headers);

        self::assertResponseIsSuccessful();

        $this->client->request('POST', $url, server: $headers);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
    }
}
