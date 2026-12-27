<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Domain\Report\Entity\Report;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/id/regenerate`.
 *
 * @author Claude
 */
final class RegenerateLinkIdActionTest extends WebTestCase
{
    use TestHelperTrait;

    /**
     * Identifier of `test1` in the fixtures.
     */
    private const string LINK1_ID = '0196cb17-b0f8-7e9c-b381-ef17aa05f3d9';

    /**
     * Shape of a UUID v7.
     */
    private const string UUID_V7_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testRegenerateIdWithMissingApiKey(): void
    {
        $this->client->request('POST', '/v1/link/test1/id/regenerate');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertErrorBody('{"code":401,"message":"The key is missing. Send it in the \"Authorization\" HTTP header."}', $this->client->getResponse()->getContent());
    }

    public function testRegenerateIdWithSuccess(): void
    {
        $this->client->request('POST', '/v1/link/test1/id/regenerate', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertMatchesRegularExpression(self::UUID_V7_PATTERN, $body['id']);
        self::assertNotSame(self::LINK1_ID, $body['id']);
        self::assertSame('test1', $body['slug']);
        self::assertNotNull($body['updatedAt']);
        self::assertSame('https://webhook.example.com/link1', $body['options']['webhook']['url']);
        self::assertSame(['link.updated'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['fields' => ['id']], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);

        $this->client->request('GET', '/v1/link/' . self::LINK1_ID);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('GET', sprintf('/v1/link/%s/manage', $body['id']), server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testRegenerateIdKeepsReports(): void
    {
        $this->client->request('POST', '/v1/link/test3/id/regenerate', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $reportId = $entityManager->getRepository(Report::class)->findOneBy(['email' => 'johndoe@domain.com'])?->id;

        $this->client->request('PATCH', '/v1/report/' . $reportId, ['status' => 'rejected'], server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ] + self::FORM_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $this->client->request('POST', '/v1/link/test3/id/regenerate', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $linkId = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['id'];

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $report = $entityManager->getRepository(Report::class)->find($reportId);

        self::assertSame($linkId, (string) $report?->link->id);
    }

    public function testRegenerateIdPastTheLimitOfTheDay(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->perClient = 1;
        });

        $headers = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

        $this->client->request('POST', '/v1/link/test1/id/regenerate', server: $headers);

        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/v1/link/test1/id/regenerate', server: $headers);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }
}
