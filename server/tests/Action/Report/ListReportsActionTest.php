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
        self::assertSame(['test3', 'test1'], array_column(array_column($body, 'link'), 'slug'));
        self::assertSame(
            ['id', 'link', 'source', 'reason', 'email', 'status', 'reviewedAt', 'createdAt', 'updatedAt'],
            array_keys($body[0])
        );
        self::assertSame('johndoe@domain.com', $body[0]['email']);
        self::assertNull($body[1]['link']['options']['webhook']);

        $this->client->request('PATCH', '/v1/report/' . $report->id, [
            'status' => 'rejected'
        ], server: self::ADMIN_HEADERS + self::FORM_HEADERS);

        self::assertCount(1, $this->listReports('?status=pending'));
        self::assertSame([$report->id->toRfc4122()], array_column($this->listReports('?status=rejected'), 'id'));
        self::assertCount(2, $this->listReports('?status='));

        $body = $this->listReports('?status=unknown');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('NO_SUCH_CHOICE_ERROR', $body['errors']['status'][0]['code']);
    }
}
