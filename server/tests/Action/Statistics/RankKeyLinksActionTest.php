<?php

declare(strict_types=1);

namespace App\Tests\Action\Statistics;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `GET /v1/api-key/statistics`.
 *
 * @author Claude
 */
final class RankKeyLinksActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * The links of another key stay out of the ranking until they join this one.
     */
    public function testRankLinks(): void
    {
        $server = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        $this->client->request('GET', '/v1/api-key/statistics');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/v1/api-key/statistics?days=12', server: $server);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('GET', '/v1/api-key/statistics', server: $server);
        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(30, $body['period']['days']);
        self::assertSame(
            [['id' => '0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', 'slug' => 'test1', 'visits' => 12]],
            $body['items']
        );

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $links = $entityManager->getRepository(Link::class);
        $links->findOneBy(['slug' => 'test2'])->apiKey = $links->findOneBy(['slug' => 'test1'])->apiKey;
        $entityManager->flush();

        $this->client->request('GET', '/v1/api-key/statistics?days=365', server: $server);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['test1', 'test2'], array_column($body['items'], 'slug'));
    }
}
