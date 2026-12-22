<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/api-key`.
 *
 * @author Claude
 */
final class GetManagementKeyActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array OWNER_HEADERS = [
        'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
    ];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testGetManagementKeyRefused(): void
    {
        $this->client->request('GET', '/v1/api-key');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/v1/api-key', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/v1/api-key', server: ['HTTP_Authorization' => 'Bearer unknown']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $apiKey = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey;
        $apiKey->expiresAt = new DateTimeImmutable('-1 day');
        $entityManager->flush();

        $this->client->request('GET', '/v1/api-key', server: self::OWNER_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertResponseHasHeader('X-RVN-Api-Key-Rotation-Deadline');
    }

    public function testGetManagementKeyWithSuccess(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->maxLinksPerKey = 5;
        });

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $apiKey = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey;
        $link = new Link();
        $link->url = 'https://www.example.com/';
        $link->slug = 'latest';
        $link->apiKey = $apiKey;

        $entityManager->persist($link);
        $entityManager->flush();

        $this->client->request('GET', '/v1/api-key', server: self::OWNER_HEADERS);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['links', 'maxLinks', 'latestSlug', 'expiresAt'], array_keys($body));
        self::assertSame([2, 5, 'latest'], [$body['links'], $body['maxLinks'], $body['latestSlug']]);
        self::assertStringStartsWith($apiKey->expiresAt->format('Y-m-d H:i'), $body['expiresAt']['date']);
    }
}
