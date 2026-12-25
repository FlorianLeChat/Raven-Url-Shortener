<?php

declare(strict_types=1);

namespace App\Tests\Action\Report;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Report\Factory\ReportFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `PATCH /v1/report/{id}`, authenticated by the administrator API key of AccessKeyFixture.
 */
final class ReviewReportActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string ADMIN_API_KEY = AccessKeyFixture::ADMIN_KEY;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Sends the review of the report of ReportFixture, against `test3`, with the given key and body.
     *
     * @param array<string, mixed> $body
     */
    private function reviewFixtureReport(array $body, ?string $apiKey = self::ADMIN_API_KEY): string
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $report = $entityManager->getRepository(Report::class)->findOneBy(['email' => 'johndoe@domain.com']);
        $headers = $apiKey === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $apiKey];

        $this->client->request('PATCH', '/v1/report/' . $report?->id, $body, server: $headers + self::FORM_HEADERS);

        return (string) $this->client->getResponse()->getContent();
    }

    public function testReviewWithoutApiKey(): void
    {
        $content = $this->reviewFixtureReport(['status' => 'accepted'], null);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer');
        self::assertErrorBody('{"code":401,"message":"The key is missing. Send it in the \"Authorization\" HTTP header."}', $content);

        $content = $this->reviewFixtureReport(['status' => 'accepted'], 'wrong_key');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody('{"code":403,"message":"This key is not valid. Check it and try again."}', $content);

        $this->client->request('PATCH', '/v1/report/0196cb20-1c4a-7d3e-9f21-5a8b7c6d4e3f', server: [
            'HTTP_AUTHORIZATION' => 'Bearer wrong_key',
            'HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(
            'Cette clé n\'est pas valide. Vérifiez-la et réessayez.',
            json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['message']
        );

        $this->client->request('PATCH', '/v1/report/0196cb20-1c4a-7d3e-9f21-5a8b7c6d4e3f', ['status' => 'accepted']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testReviewWithInvalidStatus(): void
    {
        $content = $this->reviewFixtureReport(['status' => 'pending']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"status":[{"code":"NO_SUCH_CHOICE_ERROR","value":"pending"', $content);
        self::assertStringContainsString('The value you selected is not a valid choice.', $content);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $report = $entityManager->getRepository(Report::class)->findOneBy(['email' => 'johndoe@domain.com']);

        $this->client->request('PATCH', '/v1/report/' . $report?->id, server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . self::ADMIN_API_KEY
        ], content: '{"status":"accepted"}');

        self::assertResponseStatusCodeSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        self::assertErrorBody(
            '{"code":415,"message":"Send the request body with the \"Content-Type: application/json\" HTTP header."}',
            (string) $this->client->getResponse()->getContent()
        );

        $content = $this->reviewFixtureReport(['status' => 'accepted', 'trusted' => 'maybe']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"trusted":[{"code":"INVALID_TYPE_ERROR"', $content);
    }

    public function testAcceptReport(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test3']);

        for ($report = 0; $report < 3; $report++) {
            $entityManager->persist(ReportFactory::create($link, 'Phishing'));
        }

        $entityManager->flush();

        $content = $this->reviewFixtureReport(['status' => 'accepted']);

        self::assertResponseIsSuccessful();

        $report = json_decode($content, true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('accepted', $report['status']);
        self::assertNotNull($report['reviewedAt']);
        self::assertFalse($report['link']['enabled']);
        self::assertTrue($report['link']['reported']);
    }

    public function testRejectReportOnce(): void
    {
        $content = $this->reviewFixtureReport(['status' => 'rejected', 'trusted' => true]);

        self::assertResponseIsSuccessful();

        $report = json_decode($content, true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('rejected', $report['status']);
        self::assertTrue($report['link']['enabled']);
        self::assertTrue($report['link']['trusted']);
        self::assertFalse($report['link']['reported']);
        self::assertSame(['link.report_reviewed', 'link.trusted'], self::getWebhookEvents(self::OPERATOR_WEBHOOK));
        self::assertSame(
            ['report' => $report['id'], 'status' => 'rejected'],
            self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0]['body']['data']
        );

        $content = $this->reviewFixtureReport(['status' => 'accepted']);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody('{"code":409,"message":"An administrator has already reviewed this report."}', $content);

        $this->client->request('DELETE', '/v1/link/test3', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . self::ADMIN_API_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        self::assertSame(0, $entityManager->getRepository(Report::class)->count());
    }
}
