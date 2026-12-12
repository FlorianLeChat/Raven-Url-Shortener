<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `GET /v1/link/{id|slug}/manage`.
 *
 * @author Claude
 */
final class GetManagedLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testGetManagedLinkWithoutValidApiKey(): void
    {
        $this->client->request('GET', '/v1/link/test1/manage');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertErrorBody('{"code":401,"message":"The API key is missing. Please provide it in the \"Authorization\" HTTP header."}', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/v1/link/test1/manage', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/v1/link/test3/manage', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('has been reported', (string) $this->client->getResponse()->getContent());
    }

    public function testGetManagedLinkWithSuccess(): void
    {
        $this->client->request('GET', '/v1/link/test2/manage', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('test2', $body['slug']);
        self::assertFalse($body['enabled']);

        $this->client->request('GET', '/v1/link/test1/manage', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame([], self::getWebhookEvents(self::LINK_WEBHOOK));
    }
}
