<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/link/{id|slug}/api-key/links`.
 *
 * @author Claude
 */
final class ListKeyLinksActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array OWNER_HEADERS = [
        'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
    ];

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testListKeyLinksRefused(): void
    {
        $this->client->request('GET', '/v1/link/test1/api-key/links');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/v1/link/test2/api-key/links', server: self::OWNER_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/v1/link/test4/api-key/links', server: self::ADMIN_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('GET', '/v1/link/test1/api-key/links?page=0', server: self::OWNER_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('GET', '/v1/link/test1/api-key/links?page=1000001', server: self::OWNER_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            '"code":"TOO_HIGH_ERROR","value":1000001,"message":"This value should be less than or equal to 1000000."',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testListKeyLinksWithSuccess(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $apiKey = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey;

        for ($index = 0; $index < 20; $index++) {
            $link = new Link();
            $link->url = 'https://www.example.com/';
            $link->slug = 'shared-' . $index;
            $link->apiKey = $apiKey;

            $entityManager->persist($link);
        }

        $entityManager->flush();

        $this->client->request('GET', '/v1/link/test1/api-key/links', server: self::OWNER_HEADERS);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame([21, 1, 20], [$body['total'], $body['page'], $body['pageSize']]);
        self::assertCount(20, $body['items']);
        self::assertSame('shared-19', $body['items'][0]['slug']);
        self::assertArrayNotHasKey('password', $body['items'][0]);

        $this->client->request('GET', '/v1/link/shared-3/api-key/links?page=2', server: self::OWNER_HEADERS);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['test1'], array_column($body['items'], 'slug'));
        self::assertNull($body['items'][0]['options']['apiKey']);
    }
}
