<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/link`, the search of the administrator.
 *
 * @author Claude
 */
final class SearchLinksActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Searches the links as the administrator and answers the decoded body.
     *
     * @param array<string, string|int> $parameters
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function search(array $parameters): array
    {
        $this->client->request('GET', '/v1/link?' . http_build_query($parameters), server: self::ADMIN_HEADERS);

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testSearchLinksRefused(): void
    {
        $this->client->request('GET', '/v1/link');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/v1/link', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $body = $this->search(['page' => 0]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('TOO_LOW_ERROR', $body['errors']['page'][0]['code']);

        $body = $this->search(['query' => str_repeat('a', 256)]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('This value is too long. It should have 255 characters or less.', $body['errors']['query'][0]['message']);
    }

    public function testSearchLinksWithSuccess(): void
    {
        $body = $this->search([]);

        self::assertResponseIsSuccessful();
        self::assertSame(5, $body['total']);
        self::assertSame(1, $body['page']);
        self::assertSame(20, $body['pageSize']);
        self::assertCount(5, $body['items']);

        $body = $this->search(['query' => 'TEST1']);

        self::assertSame(1, $body['total']);
        self::assertSame('test1', $body['items'][0]['slug']);
        self::assertSame('https://webhook.example.com/link1', $body['items'][0]['options']['webhook']['url']);

        $body = $this->search(['query' => '0196cb17-b0f8-7e9c-b381-ef17aa05f3d5']);

        self::assertSame('test3', $body['items'][0]['slug']);

        $body = $this->search(['query' => '%']);

        self::assertSame(0, $body['total']);

        $body = $this->search(['query' => 'youtube', 'page' => 2]);

        self::assertSame([], $body['items']);
        self::assertGreaterThan(0, $body['total']);
    }

    /**
     * Slugs of the links the search keeps, once the total is checked against them.
     *
     * @param array<string, string|int> $parameters
     * @return string[]
     *
     * @author Claude
     */
    private function searchSlugs(array $parameters): array
    {
        $body = $this->search($parameters);
        $slugs = array_column($body['items'], 'slug');

        self::assertSame(count($slugs), $body['total']);

        sort($slugs);

        return $slugs;
    }

    public function testSearchLinksSorted(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        foreach (['test3', 'test1', 'test5', 'test2', 'test4'] as $age => $slug) {
            $entityManager->getConnection()->executeStatement(
                'UPDATE link SET created_at = :date WHERE slug = :slug',
                ['date' => new DateTimeImmutable(sprintf('2026-01-0%d', $age + 1)), 'slug' => $slug],
                ['date' => Types::DATETIMETZ_IMMUTABLE]
            );
        }

        $slugs = fn (array $parameters): array => array_column($this->search($parameters)['items'], 'slug');

        self::assertSame(['test4', 'test2', 'test5', 'test1', 'test3'], $slugs([]));
        self::assertSame(['test4', 'test2', 'test5', 'test1', 'test3'], $slugs(['sort' => 'newest']));
        self::assertSame(['test3', 'test1', 'test5', 'test2', 'test4'], $slugs(['sort' => 'oldest']));

        $body = $this->search(['sort' => 'visits']);

        self::assertSame(['test1', 'test2', 'test4', 'test5', 'test3'], array_column($body['items'], 'slug'));
        self::assertSame([21, 3, 0, 0, 0], array_column($body['items'], 'totalVisits'));

        $body = $this->search(['sort' => 'random']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('NO_SUCH_CHOICE_ERROR', $body['errors']['sort'][0]['code']);
    }

    public function testSearchLinksByState(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(Link::class);

        $repository->findOneBy(['slug' => 'test1'])->expiresAt = new DateTimeImmutable('-1 minute');
        $repository->findOneBy(['slug' => 'test2'])->expiresAt = new DateTimeImmutable('+1 day');
        $repository->findOneBy(['slug' => 'test4'])->maxVisits = 3;
        $repository->findOneBy(['slug' => 'test4'])->visits = 3;
        $repository->findOneBy(['slug' => 'test5'])->maxVisits = 3;
        $entityManager->flush();

        self::assertSame(['test3'], $this->searchSlugs(['state' => 'reported']));
        self::assertSame(['test2'], $this->searchSlugs(['state' => 'disabled']));
        self::assertSame(['test4'], $this->searchSlugs(['state' => 'trusted']));
        self::assertSame(['test5'], $this->searchSlugs(['state' => 'protected']));
        self::assertSame(['test1', 'test4'], $this->searchSlugs(['state' => 'expired']));
        self::assertSame(['test4'], $this->searchSlugs(['state' => 'expired', 'query' => 'TEST4']));
        self::assertSame(['test3'], $this->searchSlugs(['state' => 'reported', 'query' => 'youtube']));

        $body = $this->search(['state' => 'expired', 'page' => 2]);

        self::assertSame([], $body['items']);
        self::assertSame(2, $body['total']);

        $body = $this->search(['state' => 'unknown']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('NO_SUCH_CHOICE_ERROR', $body['errors']['state'][0]['code']);
    }
}
