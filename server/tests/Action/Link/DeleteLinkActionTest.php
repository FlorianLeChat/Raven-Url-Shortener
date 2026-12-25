<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `DELETE /v1/link/{id|slug}`.
 *
 * @author Florian Trayon
 */
final class DeleteLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testDeleteLinkWithMissingApiKey(): void
    {
        $this->client->request('DELETE', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":401,"message":"The key is missing. Send it in the \"Authorization\" HTTP header."}', $content);
    }

    public function testDeleteLinkWithInvalidApiKey(): void
    {
        $this->client->request('DELETE', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'TEST'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This key is not valid. Check it and try again."}', $content);

        $this->client->request('DELETE', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d7', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testDeleteDisabledLink(): void
    {
        $this->client->request('DELETE', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d0', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testDeleteReportedLink(): void
    {
        $this->client->request('DELETE', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d5', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This short link was reported and is waiting for an administrator to review it. It cannot be reached until then."}', $content);
    }

    public function testDeleteLinkWithPendingReport(): void
    {
        $this->client->request('POST', '/v1/link/test1/report', ['reason' => 'Phishing page']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('DELETE', '/v1/link/test1', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody(
            '{"code":403,"message":"This short link was reported. You can change or delete it once an administrator '
            . 'has reviewed the report."}',
            (string) $this->client->getResponse()->getContent()
        );

        $this->client->request('DELETE', '/v1/link/test1', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testDeleteLinkWithInvalidUuid(): void
    {
        $this->client->request('DELETE', '/v1/link/phpunit', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testDeleteLinkWithSuccess(): void
    {
        $this->client->request('DELETE', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(['link.deleted'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['reason' => 'owner'], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);

        $this->client->request('DELETE', '/v1/link/test4', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame(['reason' => 'admin'], self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0]['body']['data']);
    }
}
