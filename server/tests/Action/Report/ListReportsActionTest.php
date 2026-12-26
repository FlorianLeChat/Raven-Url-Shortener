<?php

declare(strict_types=1);

namespace App\Tests\Action\Report;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Report\Factory\ReportFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/report`, on the report of ReportFixture against `test3` and a newer one against `test1`.
 *
 * @author Claude
 */
final class ListReportsActionTest extends WebTestCase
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
     * Lists the reports as the administrator and answers the decoded body.
     *
     * @return array<mixed>
     *
     * @author Claude
     */
    private function listReports(string $query): array
    {
        $this->client->request('GET', '/v1/report' . $query, server: self::ADMIN_HEADERS);

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testListReports(): void
    {
        $this->client->request('GET', '/v1/report');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);
        $report = ReportFactory::create($link, 'Phishing page');

        $entityManager->persist($report);
        $entityManager->flush();

        $body = $this->listReports('');

        self::assertResponseIsSuccessful();
        self::assertSame(['test3', 'test1'], array_column(array_column($body['items'], 'link'), 'slug'));
        self::assertSame([2, 1, 20], [$body['total'], $body['page'], $body['pageSize']]);
        self::assertSame(
            [
                'id', 'link', 'source', 'suspectedUrl', 'reason', 'email', 'status', 'reviewedAt', 'createdAt',
                'updatedAt', 'totalVisits'
            ],
            array_keys($body['items'][0])
        );
        self::assertSame('johndoe@domain.com', $body['items'][0]['email']);
        self::assertNull($body['items'][1]['link']['options']['webhook']);
        self::assertSame([0, 21], array_column($body['items'], 'totalVisits'));

        $this->client->request('PATCH', '/v1/report/' . $report->id, [
            'status' => 'rejected'
        ], server: self::ADMIN_HEADERS + self::FORM_HEADERS);

        self::assertSame(1, $this->listReports('?status=pending')['total']);
        self::assertSame(
            [$report->id->toRfc4122()],
            array_column($this->listReports('?status=rejected')['items'], 'id')
        );
        self::assertCount(2, $this->listReports('?status=')['items']);

        $body = $this->listReports('?status=unknown');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('NO_SUCH_CHOICE_ERROR', $body['errors']['status'][0]['code']);

        $body = $this->listReports('?page=0');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('TOO_LOW_ERROR', $body['errors']['page'][0]['code']);
    }

    /**
     * Twenty reports fill the first page, the oldest first, and the last ones follow on the second.
     *
     * @author Claude
     */
    public function testListReportsByPage(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);

        for ($index = 0; $index < 21; $index++) {
            $entityManager->persist(ReportFactory::create($link, sprintf('Report %02d', $index)));
        }

        $entityManager->flush();

        $first = $this->listReports('');
        $second = $this->listReports('?page=2');

        self::assertCount(20, $first['items']);
        self::assertCount(2, $second['items']);
        self::assertSame([22, 22], [$first['total'], $second['total']]);
        self::assertSame(2, $second['page']);
        self::assertSame([], array_intersect(
            array_column($first['items'], 'id'),
            array_column($second['items'], 'id')
        ));
        self::assertSame([], $this->listReports('?page=3')['items']);
    }
}
