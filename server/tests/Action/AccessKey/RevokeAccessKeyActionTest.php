<?php

declare(strict_types=1);

namespace App\Tests\Action\AccessKey;

use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `DELETE /v1/access-key/{id}`, and of the access keys refused in the `X-RVN-Api-Key` header.
 */
final class RevokeAccessKeyActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    private const string FULL_KEY = 'ysvT1q67SCh7h+jAqC/gbrISbIMsuCBONZL4sK8/Urs=';
    private const string EXPIRED_KEY = 'hbUS0gq8vnS1We2OZXeEntKRHcIfyTxV6daeVYLg2IA=';
    private const string REVOKED_KEY = '8Tn5q3RP4gg//sM0VrmKpAjDnacq0VfYxXWvB1db81I=';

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

    /**
     * Creates a link with the access key in the `X-RVN-Api-Key` header, and answers the response body.
     *
     * @return array<mixed>
     */
    private function createLinkWithAccessKey(string $accessKey): array
    {
        $this->client->request('POST', '/v1/link', ['url' => 'https://raven.example.com/'], server: [
            'HTTP_X_RVN_API_KEY' => $accessKey
        ]);

        return $this->getResponseBody();
    }

    public function testRevokeAccessKey(): void
    {
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $fullKey = $entityManager->getRepository(AccessKey::class)->findOneBy(['name' => 'full']);
        $uri = '/v1/access-key/' . $fullKey?->id;

        $this->createLinkWithAccessKey(self::FULL_KEY);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->requestAsAdmin('DELETE', $uri);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"active":false', (string) $this->client->getResponse()->getContent());

        $this->requestAsAdmin('DELETE', $uri);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(
            '{"code":409,"message":"This access key has already been revoked."}',
            (string) $this->client->getResponse()->getContent()
        );

        $this->createLinkWithAccessKey(self::FULL_KEY);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testRevokeAccessKeyInUse(): void
    {
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $adminKey = $entityManager->getRepository(AccessKey::class)->findOneBy(['name' => 'admin']);

        $this->requestAsAdmin('DELETE', '/v1/access-key/' . $adminKey?->id);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(
            '{"code":409,"message":"This request is sent with this access key: change or revoke it with another '
                . 'administrator key."}',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testRefusedAccessKeys(): void
    {
        foreach ([self::EXPIRED_KEY, self::REVOKED_KEY, 'unknown-key'] as $accessKey) {
            $this->createLinkWithAccessKey($accessKey);

            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        }
    }
}
