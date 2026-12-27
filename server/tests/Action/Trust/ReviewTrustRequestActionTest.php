<?php

declare(strict_types=1);

namespace App\Tests\Action\Trust;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v1/trust-request` and `PATCH /v1/trust-request/{id}`, on a request of `test1` filed by its owner.
 *
 * @author Claude
 */
final class ReviewTrustRequestActionTest extends WebTestCase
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
     * Files a trust request of `test1` with its API key and answers its identifier.
     *
     * @author Claude
     */
    private function requestTrust(): string
    {
        $this->client->request('POST', '/v1/link/test1/trust-request', ['reason' => 'My own video channel'], server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['id'];
    }

    /**
     * Sends the decision on the request as the administrator and answers the decoded body.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function review(string $id, string $status): array
    {
        $this->client->request('PATCH', '/v1/trust-request/' . $id, ['status' => $status], server: self::ADMIN_HEADERS + self::FORM_HEADERS);

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testListTrustRequests(): void
    {
        $this->client->request('GET', '/v1/trust-request');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $id = $this->requestTrust();

        $this->client->request('GET', '/v1/trust-request', server: self::ADMIN_HEADERS);

        self::assertResponseIsSuccessful();

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertCount(1, $body['items']);
        self::assertSame($id, $body['items'][0]['id']);
        self::assertSame('test1', $body['items'][0]['link']['slug']);
        self::assertSame([1, 1, 20], [$body['total'], $body['page'], $body['pageSize']]);

        $this->client->request('GET', '/v1/trust-request?status=accepted', server: self::ADMIN_HEADERS);

        self::assertSame(
            '{"items":[],"total":0,"page":1,"pageSize":20}',
            $this->client->getResponse()->getContent()
        );

        $this->client->request('GET', '/v1/trust-request?page=1000001', server: self::ADMIN_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('GET', '/v1/trust-request?status=', server: self::ADMIN_HEADERS);

        self::assertStringContainsString('"total":1,', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/v1/trust-request?status=unknown', server: self::ADMIN_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"status":[{"code":"NO_SUCH_CHOICE_ERROR","value":"unknown"', (string) $this->client->getResponse()->getContent());
    }

    public function testChangeLinkDuringItsReview(): void
    {
        $id = $this->requestTrust();
        $owner = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];
        $change = ['field' => 'url', 'value' => 'https://www.example.com/'];

        $this->client->request('PATCH', '/v1/link/test1', $change, server: $owner + self::FORM_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(
            '{"code":409,"message":"This short link cannot be changed while its trust request waits for an administrator."}',
            (string) $this->client->getResponse()->getContent()
        );

        $this->client->request('PATCH', '/v1/link/test1', $change, server: self::ADMIN_HEADERS + self::FORM_HEADERS);

        self::assertResponseIsSuccessful();

        $this->review($id, 'rejected');
        $this->client->request('PATCH', '/v1/link/test1', $change, server: $owner + self::FORM_HEADERS);

        self::assertResponseIsSuccessful();
    }

    public function testAcceptRequestOfAnotherAddress(): void
    {
        $id = $this->requestTrust();
        $change = ['field' => 'url', 'value' => 'https://www.example.com/'];

        $this->client->request('PATCH', '/v1/link/test1', $change, server: self::ADMIN_HEADERS + self::FORM_HEADERS);

        $body = $this->review($id, 'accepted');

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertStringStartsWith('The target address of this short link changed', (string) $body['message']);

        $body = $this->review($id, 'rejected');

        self::assertResponseIsSuccessful();
        self::assertSame('https://www.example.com/', $body['link']['url']);
        self::assertStringStartsWith('https://www.youtube.com/', (string) $body['requestedUrl']);
        self::assertFalse($body['link']['trusted']);
    }

    public function testAcceptTrustRequest(): void
    {
        $id = $this->requestTrust();

        $body = $this->review($id, 'pending');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertArrayHasKey('status', $body['errors']);

        $body = $this->review($id, 'accepted');

        self::assertResponseIsSuccessful();
        self::assertSame('accepted', $body['status']);
        self::assertNotNull($body['reviewedAt']);
        self::assertTrue($body['link']['trusted']);
        self::assertSame(['link.updated', 'link.trusted'], self::getWebhookEvents(self::LINK_WEBHOOK));

        $body = $this->review($id, 'rejected');

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertSame('An administrator has already reviewed this trust request.', $body['message']);
    }

    public function testRejectTrustRequest(): void
    {
        $body = $this->review($this->requestTrust(), 'rejected');

        self::assertResponseIsSuccessful();
        self::assertSame('rejected', $body['status']);
        self::assertFalse($body['link']['trusted']);
        self::assertSame([], self::getWebhookEvents(self::LINK_WEBHOOK));
    }
}
