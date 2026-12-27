<?php

declare(strict_types=1);

namespace App\Tests\Action\Trust;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use App\Tests\TestHelperTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/trust-request`.
 *
 * @author Claude
 */
final class RequestLinkTrustActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array LINK1_HEADERS = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testRequestTrustRefused(): void
    {
        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'Short'], server: self::LINK1_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"reason":[{"code":"TOO_SHORT_ERROR"', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => "My own \x00 channel"], server: self::LINK1_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"reason":[{"code":"REGEX_FAILED_ERROR"', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/v1/link/test4/trust-request', ['reason' => 'My own video channel'], server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody('{"code":409,"message":"This short link is already trusted."}', $this->client->getResponse()->getContent());
    }

    public function testRequestTrustWithSuccess(): void
    {
        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => '  My own video channel  '], server: self::LINK1_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('My own video channel', $body['reason']);
        self::assertSame('pending', $body['status']);
        self::assertSame('test1', $body['link']['slug']);
        self::assertNull($body['reviewedAt']);
        self::assertSame([], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['link.trust_requested'], self::getWebhookEvents(self::OPERATOR_WEBHOOK));
        self::assertSame(
            ['request' => $body['id'], 'reason' => 'My own video channel'],
            self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0]['body']['data']
        );

        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel'], server: self::LINK1_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody('{"code":409,"message":"A trust request for this short link is already waiting for an administrator."}', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/v1/link/test1/manage', server: self::LINK1_HEADERS);

        $managed = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame($body['id'], $managed['trustRequest']['id']);
        self::assertSame('pending', $managed['trustRequest']['status']);
        self::assertArrayNotHasKey('link', $managed['trustRequest']);
    }

    public function testRequestTrustAgainAfterTheDelay(): void
    {
        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel'], server: self::LINK1_HEADERS);

        $id = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['id'];

        $this->client->request('PATCH', '/v1/trust-request/' . $id, ['status' => 'rejected'], server: [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel'], server: self::LINK1_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertErrorBody('{"code":429,"message":"You can request trust for this short link once every 30 days."}', $this->client->getResponse()->getContent());
        self::assertEqualsWithDelta(30 * 86_400, (int) $this->client->getResponse()->headers->get('Retry-After'), 60);

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->trustRequests->delayDays = 10;
        });

        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel'], server: self::LINK1_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertEqualsWithDelta(10 * 86_400, (int) $this->client->getResponse()->headers->get('Retry-After'), 60);

        self::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE trust_request SET created_at = :date',
            ['date' => new DateTimeImmutable('-11 days')],
            ['date' => Types::DATETIMETZ_IMMUTABLE]
        );
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel'], server: self::LINK1_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testRequestTrustPastTheLimitOfTheDay(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->perClient = 1;
        });

        $this->client->request('POST', '/v1/link/test1/id/regenerate', server: self::LINK1_HEADERS);
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel'], server: self::LINK1_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }
}
