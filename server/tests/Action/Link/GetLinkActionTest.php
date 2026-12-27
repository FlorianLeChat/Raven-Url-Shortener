<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use DateTimeImmutable;
use Monolog\LogRecord;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Monolog\Handler\TestHandler;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\Enum\MaxVisitsAction;
use App\Domain\Statistics\Entity\VisitCount;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/link/{id|slug}`.
 *
 * @author Florian Trayon
 */
final class GetLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    /**
     * Summary line of a request (see RequestLogSubscriber), written once the response is sent: the queries logged
     *  after it come from the worker that delivers the events (see MessengerWorkerRunner), not from the request.
     */
    private const string REQUEST_SUMMARY = '{method} {path} {status} ({duration_ms} ms)';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testGetExpiredLinkDetails(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test5']);
        $link->expiresAt = new DateTimeImmutable('-1 hour');
        $entityManager->flush();

        $this->client->request('GET', '/v1/link/test5');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/v1/link/test5', server: ['HTTP_Authorization' => 'Password password123']);

        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
        self::assertErrorBody(
            '{"code":410,"message":"This short link has expired."}',
            $this->client->getResponse()->getContent()
        );
    }

    public function testGetLinkDetailsWithVisitLimit(): void
    {
        $this->setVisitLimit('test5', MaxVisitsAction::Expire);

        $this->client->request('GET', '/v1/link/test5', server: ['HTTP_Authorization' => 'Password haha']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/v1/link/test5', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->getResponseOptions()['visits']);
        self::assertSame([], self::getWebhookEvents(self::OPERATOR_WEBHOOK));

        $this->client->request('GET', '/v1/link/test5', server: ['HTTP_Authorization' => 'Password password123']);

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->getResponseOptions()['visits']);
        self::assertGreaterThanOrEqual(new DateTimeImmutable('today'), $this->getVisitedAt('test5'));
        self::assertSame(['other other desktop ' => 1], $this->getVisitCounts('test5'));

        $this->client->request('GET', '/v1/link/test5', server: ['HTTP_Authorization' => 'Password password123']);

        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
        self::assertErrorBody(
            '{"code":410,"message":"This short link has reached its visit limit."}',
            $this->client->getResponse()->getContent()
        );
    }

    public function testCountOneVisitPerClient(): void
    {
        $this->setVisitLimit('test1', MaxVisitsAction::Expire, 2);

        foreach (['203.0.113.1' => 1, '203.0.113.2' => 2] as $address => $visits) {
            $this->client->request('GET', '/v1/link/test1', server: ['REMOTE_ADDR' => $address]);

            self::assertResponseIsSuccessful();
            self::assertSame($visits, $this->getResponseOptions()['visits']);

            if ($visits === 1) {
                $this->client->request('GET', '/v1/link/test1', server: ['REMOTE_ADDR' => $address]);

                self::assertResponseIsSuccessful();
                self::assertSame(1, $this->getResponseOptions()['visits']);
                self::assertSame(2, $this->getVisitCounts('test1')['other other desktop ']);
            }
        }

        $this->client->request('GET', '/v1/link/test1', server: ['REMOTE_ADDR' => '203.0.113.1']);

        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
    }

    public function testGetLinkDetailsWithVisitLimitDeletion(): void
    {
        $this->setVisitLimit('test1', MaxVisitsAction::Delete);

        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->getResponseOptions()['visits']);

        $events = ['link.visited', 'link.max_visits_reached', 'link.deleted'];
        $requests = self::getWebhookRequests(self::LINK_WEBHOOK);

        self::assertSame($events, self::getWebhookEvents(self::OPERATOR_WEBHOOK));
        self::assertSame($events, self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['action' => 'delete'], $requests[1]['body']['data']);
        self::assertSame(['reason' => 'max_visits'], $requests[2]['body']['data']);
        self::assertSame(
            ['visited', 'max_visits_reached', 'deleted'],
            array_map(static fn (string $topic): string => basename($topic), self::getMqttTopics())
        );
        self::assertSame(
            ['raven/test1/visited', 'raven/test1/max_visits_reached', 'raven/test1/deleted'],
            self::getMqttTopics(self::LINK_BROKER)
        );

        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testKeepReportedLinkOnLastVisit(): void
    {
        $this->setVisitLimit('test1', MaxVisitsAction::Delete);
        $this->client->request('POST', '/v1/link/test1/report', ['reason' => 'Phishing page']);
        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseIsSuccessful();
        self::assertNotContains('link.deleted', self::getWebhookEvents(self::OPERATOR_WEBHOOK));

        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
    }

    /**
     * Gives the link a visit limit, one by default, none counted yet, and a last visit two days ago.
     */
    private function setVisitLimit(string $slug, MaxVisitsAction $action, int $maxVisits = 1): Link
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => $slug]);
        $link->maxVisits = $maxVisits;
        $link->maxVisitsAction = $action;
        $link->visitedAt = new DateTimeImmutable('-2 days');
        $entityManager->flush();

        return $link;
    }

    /**
     * Reads the options of the link in the last response.
     *
     * @return array<string, mixed>
     */
    private function getResponseOptions(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['options'];
    }

    public function testGetLockedLinkDetails(): void
    {
        $this->client->request('GET', '/v1/link/test2');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody(
            '{"code":403,"message":"This short link was disabled by its owner or by an administrator."}',
            $this->client->getResponse()->getContent()
        );

        $this->client->request('GET', '/v1/link/test3');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/v1/link/test3', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseIsSuccessful();
    }

    public function testGetLinkDetailsWithInvalidUuid(): void
    {
        $this->client->request('GET', '/v1/link/111b8c4-0a2d-4f3e-bb5f-7a9e6c3d8f1b');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testGetLinkDetailsWithInvalidSlug(): void
    {
        $this->client->request('GET', '/v1/link/slug-not-found', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertErrorBody(
            '{"code":404,"message":"La ressource demandée est introuvable."}',
            $this->client->getResponse()->getContent()
        );
    }

    public function testGetLinkDetailsWithMissingPassword(): void
    {
        $this->client->request('GET', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d7');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":401,"message":"This short link is protected by a password. Send it in the \"Authorization\" HTTP header."}', $content);
    }

    /**
     * The limits of the passwords come from the settings: a second wrong one locks the link for its client.
     */
    public function testWrongPasswordsPastTheLimitOfTheInstance(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->rateLimits->passwordFailures = 2;
        });

        foreach ([Response::HTTP_FORBIDDEN, Response::HTTP_FORBIDDEN, Response::HTTP_TOO_MANY_REQUESTS] as $status) {
            $this->client->request('GET', '/v1/link/test5', server: ['HTTP_Authorization' => 'Password haha']);

            self::assertResponseStatusCodeSame($status);
        }
    }

    public function testGetLinkDetailsWithInvalidPassword(): void
    {
        $this->client->request('GET', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d7', server: [
            'HTTP_Authorization' => 'Password haha'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"Wrong password for this short link. Check it and try again."}', $content);

        for ($attempt = 2; $attempt <= 10; $attempt++) {
            $this->client->request('GET', '/v1/link/test5', server: ['HTTP_Authorization' => 'Password haha']);
        }

        $this->client->request('GET', '/v1/link/test5', server: ['HTTP_Authorization' => 'Password password123']);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertErrorBody(
            '{"code":429,"message":"Too many wrong passwords for this short link. Try again later."}',
            $this->client->getResponse()->getContent()
        );

        $this->client->request('GET', '/v1/link/test5', server: [
            'HTTP_Authorization' => 'Password password123',
            'REMOTE_ADDR' => '203.0.113.7'
        ]);

        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d7', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseIsSuccessful();
    }

    public function testGetLinkDetailsWithValidUuid(): void
    {
        $this->client->request('GET', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Password haha'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertErrorBody(
            '{"code":400,"message":"This short link has no password. Remove the \\"Authorization\\" HTTP header."}',
            $this->client->getResponse()->getContent()
        );

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey->webhook->failures = 3;
        $entityManager->flush();

        $this->client->request('GET', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9');

        self::assertResponseIsSuccessful();
        self::assertJson($this->client->getResponse()->getContent());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);

        self::assertSame(0, $link->apiKey->webhook->failures);
    }

    /**
     * Finds the queries that read the database before the end of the request.
     *
     * @return LogRecord[]
     *
     * @author Claude
     */
    private static function findReads(TestHandler $handler): array
    {
        $records = $handler->getRecords();
        $messages = array_map(static fn (LogRecord $record): string => $record->message, $records);

        return array_filter(
            array_slice($records, 0, (int) array_search(self::REQUEST_SUMMARY, $messages, true)),
            static fn (LogRecord $record): bool => str_starts_with($record->context['sql'] ?? '', 'SELECT')
        );
    }

    /**
     * Only the first visit of a group counts the groups of the day: the next ones read the link and the settings alone.
     */
    public function testReadsOfAKnownVisitor(): void
    {
        $reads = [];

        $this->client->disableReboot();

        for ($visit = 0; $visit < 2; $visit++) {
            $handler = new TestHandler();
            self::getContainer()->get('logger')->pushHandler($handler);

            $this->client->request('GET', '/v1/link/test1?referrer=www.example.com');

            self::assertResponseIsSuccessful();
            $reads[] = count(self::findReads($handler));
        }

        self::assertSame([3, 2], $reads);
    }

    public function testGetLinkDetailsWithValidSlug(): void
    {
        $today = new DateTimeImmutable('today');

        $this->setVisitedAt($today);

        $handler = new TestHandler();
        self::getContainer()->get('logger')->pushHandler($handler);

        $this->client->request('GET', '/v1/link/test1?referrer=www.Example.com', server: [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 '
                . '(KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'
        ]);

        $reads = self::findReads($handler);
        $settingsReads = array_filter(
            $reads,
            static fn (LogRecord $record): bool => str_contains($record->context['sql'], 'link_creation')
        );

        self::assertResponseIsSuccessful();
        self::assertCount(3, $reads);
        self::assertCount(1, $settingsReads);
        self::assertJson($this->client->getResponse()->getContent());
        self::assertEquals($today, $this->getVisitedAt());
        self::assertSame(1, $this->getVisitCounts('test1')['safari ios mobile example.com']);
        self::assertSignedVisit(self::LINK_WEBHOOK, 'webhook_secret');
        self::assertSignedVisit(self::OPERATOR_WEBHOOK, 'operator_secret');
        self::assertSame(
            ['raven/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9/visited'],
            self::getMqttTopics()
        );

        $this->setVisitedAt(new DateTimeImmutable('-2 days'));
        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual($today, $this->getVisitedAt());
    }

    /**
     * Checks the webhook received `link.visited` for `test1`, signed with the secret over the timestamp and the body,
     *  and that the body describes neither the API key nor the webhook of the link.
     */
    private static function assertSignedVisit(string $url, string $secret): void
    {
        $request = self::getWebhookRequests($url)[0];
        $headers = [];

        foreach ($request['headers'] as $line) {
            [$name, $value] = explode(': ', $line, 2);
            $headers[strtolower($name)] = $value;
        }

        $body = json_encode($request['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signature = hash_hmac('sha256', $headers['x-rvn-timestamp'] . '.' . $body, $secret);

        self::assertSame('link.visited', $headers['x-rvn-event']);
        self::assertSame($request['body']['id'], $headers['x-rvn-delivery']);
        self::assertSame('sha256=' . $signature, $headers['x-rvn-signature']);
        self::assertSame('test1', $request['body']['link']['slug']);
        self::assertArrayNotHasKey('apiKey', $request['body']['link']['options']);
        self::assertArrayNotHasKey('webhook', $request['body']['link']['options']);
    }

    /**
     * Reads the visit counts of a link, by group of visitors (browser, operating system, device and referrer host).
     *
     * @return array<string, int>
     */
    private function getVisitCounts(string $slug): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => $slug]);
        $counts = [];

        foreach ($entityManager->getRepository(VisitCount::class)->findBy(['link' => $link]) as $visitCount) {
            $group = implode(' ', [
                $visitCount->browser->value,
                $visitCount->operatingSystem->value,
                $visitCount->device->value,
                $visitCount->referrerHost
            ]);
            $counts[$group] = $visitCount->visits;
        }

        return $counts;
    }

    /**
     * Writes the last visit date of `test1` in the database.
     */
    private function setVisitedAt(DateTimeImmutable $visitedAt): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->visitedAt = $visitedAt;
        $entityManager->flush();
    }

    /**
     * Reads the last visit date of a link from the database.
     */
    private function getVisitedAt(string $slug = 'test1'): ?DateTimeImmutable
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(Link::class)->findOneBy(['slug' => $slug])->visitedAt;
    }

    /**
     * The right password counts too: each check costs a bcrypt computation.
     *
     * @author Claude
     */
    public function testGetLinkDetailsWithTooManyPasswords(): void
    {
        $server = ['HTTP_Authorization' => 'Password password123', 'REMOTE_ADDR' => '203.0.113.8'];

        for ($visit = 1; $visit <= 20; $visit++) {
            $this->client->request('GET', '/v1/link/test5', server: $server);

            self::assertResponseIsSuccessful();
        }

        $this->client->request('GET', '/v1/link/test5', server: $server);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertErrorBody(
            '{"code":429,"message":"Too many passwords sent in a short time. Try again in a minute."}',
            $this->client->getResponse()->getContent()
        );
    }

    public function testGetLinkDetailsWithValidPassword(): void
    {
        $this->client->request('GET', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d7', server: [
            'HTTP_Authorization' => 'Password password123'
        ]);

        self::assertResponseIsSuccessful();
        self::assertJson($this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('Cache-Control', 'no-cache, private');

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $password = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test5'])->password;

        self::assertSame(13, password_get_info($password)['options']['cost']);
        self::assertTrue(password_verify('password123', $password));
    }
}
