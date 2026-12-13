<?php

declare(strict_types=1);

namespace App\Tests\Action\AccessKey;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/access-key`, which an access key never opens.
 */
final class ListAccessKeysActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    private const string FULL_KEY = 'ysvT1q67SCh7h+jAqC/gbrISbIMsuCBONZL4sK8/Urs=';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Sends a JSON request as an administrator.
     *
     * @param array<string, mixed> $body
     */
    private function requestAsAdmin(string $method, string $uri, array $body = []): void
    {
        $this->client->request($method, $uri, server: self::ADMIN_HEADERS + self::JSON_HEADERS, content: json_encode(
            $body,
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Decodes the JSON body of the last response.
     *
     * @return array<mixed>
     */
    private function getResponseBody(): array
    {
        $content = (string) $this->client->getResponse()->getContent();

        /** @var array<mixed> */
        return json_decode($content, true, flags: JSON_THROW_ON_ERROR);
    }

    public function testAccessKeyNeverOpensAdministratorRoutes(): void
    {
        $this->client->request('GET', '/v1/access-key', server: ['HTTP_X_RVN_API_KEY' => self::FULL_KEY]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('DELETE', '/v1/access-key/01a2239e-23a4-771b-b71b-c2981e342853');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/v1/access-key', server: [
            'HTTP_X_RVN_API_KEY' => self::FULL_KEY,
            'HTTP_Authorization' => 'Bearer ' . self::FULL_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testListAccessKeys(): void
    {
        $this->requestAsAdmin('GET', '/v1/access-key');

        self::assertResponseIsSuccessful();

        $accessKeys = $this->getResponseBody();
        $activeKeys = array_column($accessKeys, 'active', 'name');

        self::assertSame(
            ['admin' => true, 'full' => true, 'trusted' => true, 'expired' => false, 'revoked' => false],
            $activeKeys
        );
        self::assertSame([null], array_unique(array_column($accessKeys, 'key')));
    }
}
