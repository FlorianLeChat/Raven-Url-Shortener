<?php

declare(strict_types=1);

namespace App\Tests\Action\Statistics;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/link/{id|slug}/statistics`.
 *
 * @author Claude
 */
final class GetLinkStatisticsActionTest extends WebTestCase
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
     * Requests the statistics of a link with a credential and decodes the body.
     *
     * @return array<string, mixed>
     */
    private function requestStatistics(string $uri, string $apiKey): array
    {
        $this->client->request('GET', $uri, server: ['HTTP_Authorization' => 'Bearer ' . $apiKey]);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testGetLinkStatisticsRefused(): void
    {
        $this->client->request('GET', '/v1/link/test1/statistics');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->requestStatistics('/v1/link/test1/statistics', 'i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo=');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->requestStatistics('/v1/link/test3/statistics', AccessKeyFixture::ADMIN_KEY);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->requestStatistics('/v1/link/test1/statistics?days=12', '7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            'numbers of days: 7, 30, 90, 365.',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testGetLinkStatisticsWithSuccess(): void
    {
        $body = $this->requestStatistics('/v1/link/test1/statistics', '7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=');

        self::assertResponseIsSuccessful();
        self::assertSame(30, $body['period']['days']);
        self::assertCount(30, $body['daily']);
        self::assertSame(12, $body['total']);
        self::assertSame(7, $body['daily'][29]['visits']);
        self::assertSame($body['period']['to'], $body['daily'][29]['date']);

        $body = $this->requestStatistics('/v1/link/test2/statistics?days=365', AccessKeyFixture::ADMIN_KEY);

        self::assertResponseIsSuccessful();
        self::assertCount(365, $body['daily']);
        self::assertSame(3, $body['total']);
        self::assertSame(['direct' => 3, 'external' => 0, 'hosts' => []], $body['referrers']);
    }
}
