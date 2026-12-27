<?php

declare(strict_types=1);

namespace App\Tests\Action\Report;

use App\Tests\TestHelperTrait;
use App\Domain\Report\Entity\Report;
use App\Tests\Mock\DnsRecordResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/report`.
 *
 * @author Florian Trayon
 */
final class ReportLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testReportWithInvalidData(): void
    {
        $this->client->request('POST', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d0/report', [
            'email' => 'johndoe@' . DnsRecordResolver::NO_RECORD_HOST
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('TOO_SHORT_ERROR', $content);
        self::assertStringContainsString('UNDELIVERABLE_ERROR', $content);
        self::assertStringContainsString('The domain of this email address cannot receive mail.', $content);

        $this->client->request('POST', '/v1/link/test1/report', ['reason' => "This is \x00 a test"]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"reason":[{"code":"REGEX_FAILED_ERROR"', (string) $this->client->getResponse()->getContent());
    }

    public function testReportWithTooManyEmailChecks(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->checksPerClient = 1;
        });

        foreach (['short', 'This link is a phishing page.'] as $reason) {
            $this->client->request('POST', '/v1/link/test1/report', [
                'email' => 'johndoe@domain.com',
                'reason' => $reason
            ]);
        }

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
        self::assertStringContainsString(
            'Your network has sent too many email addresses to check today.',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testReportWithExistingEmail(): void
    {
        $this->client->request('POST', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d5/report', [
            'email' => 'johndoe@domain.com',
            'reason' => 'This is a test'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $reports = $entityManager->getRepository(Report::class)->findBy(['email' => 'johndoe@domain.com']);

        self::assertCount(1, $reports);
        self::assertSame([], self::getWebhookEvents(self::OPERATOR_WEBHOOK));

        foreach (['johndoe@domain.com', 'unknown@domain.com'] as $email) {
            $this->client->request('POST', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d5/report', [
                'email' => $email,
                'reason' => 'This is a test'
            ]);

            self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        }
    }

    /**
     * Reports the link from another address each time.
     *
     * @author Claude
     */
    private function reportFrom(string $identifier, int $clients): void
    {
        for ($client = 1; $client <= $clients; $client++) {
            $this->client->request('POST', '/v1/link/' . $identifier . '/report', [
                'reason' => 'Inappropriate content'
            ], server: ['REMOTE_ADDR' => '203.0.113.' . $client]);

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        }
    }

    public function testLockAfterThreeReports(): void
    {
        $this->reportFrom('test1', 2);
        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"reported":false', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/v1/link/test1/report', ['reason' => 'Inappropriate content']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testReportTrustedLink(): void
    {
        $this->reportFrom('0196cb17-b0f8-7e9c-b381-ef17aa05f3d6', 4);

        self::assertNotSame([], self::getWebhookEvents(self::OPERATOR_WEBHOOK));

        $this->client->request('GET', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d6');

        self::assertResponseIsSuccessful();

        $link = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame([true, true], [$link['trusted'], $link['reported']]);
    }

    public function testReportMaximumReached(): void
    {
        $this->reportFrom('0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', 3);

        $this->client->request('POST', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9/report', [
            'reason' => 'Inappropriate content',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":429,"message":"This link has reached its maximum number of reports (3) and cannot be reported again."}', $content);
    }

    public function testReportOncePerClient(): void
    {
        $url = '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9/report';
        $body = ['reason' => 'Inappropriate content'];

        $this->client->request('POST', $url, $body);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('POST', $url, $body);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
        self::assertErrorBody(
            '{"code":429,"message":"Your network has already reported this link in the last 30 days."}',
            $this->client->getResponse()->getContent()
        );

        $this->client->request('POST', $url, $body, server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testReportSuccessfully(): void
    {
        $this->client->request('POST', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9/report', [
            'reason' => 'Inappropriate content',
        ], server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);

        self::assertResponseIsSuccessful();

        $content = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $report = $entityManager->find(Report::class, $content['id']);

        self::assertSame('pending', $content['status']);
        self::assertSame(['id', 'reason', 'status', 'createdAt'], array_keys($content));
        self::assertSame('fr', $report?->locale);
        self::assertSame([], self::getWebhookEvents(self::LINK_WEBHOOK));

        $event = self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0]['body'];

        self::assertSame('link.reported', $event['event']);
        self::assertSame(['report' => $content['id'], 'reason' => 'Inappropriate content'], $event['data']);
    }

    public function testReportRulesOfTheAdministrator(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->reports->lockingReports = 2;
            $settings->links->reports->trustedMax = 1;
            $settings->links->reports->perClientDaily = 1;
        });

        $this->reportFrom('test1', 2);
        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $trusted = '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d6/report';

        $this->client->request('POST', $trusted, ['reason' => 'Phishing page'], server: ['REMOTE_ADDR' => '203.0.113.1']);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $this->client->request('POST', $trusted, ['reason' => 'Phishing page'], server: ['REMOTE_ADDR' => '203.0.113.9']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('POST', $trusted, ['reason' => 'Phishing page'], server: ['REMOTE_ADDR' => '203.0.113.10']);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertStringContainsString('maximum number of reports (1)', (string) $this->client->getResponse()->getContent());
    }
}
