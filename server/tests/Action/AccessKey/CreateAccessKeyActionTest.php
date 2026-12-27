<?php

declare(strict_types=1);

namespace App\Tests\Action\AccessKey;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/access-key`.
 */
final class CreateAccessKeyActionTest extends WebTestCase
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
     * Sends a JSON request as an administrator.
     *
     * @param array<string, mixed> $body
     */
    private function requestAsAdmin(string $method, string $uri, array $body = []): void
    {
        $this->client->request($method, $uri, server: self::ADMIN_HEADERS + self::JSON_HEADERS, content: json_encode(
            $body,
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Decodes the JSON body of the last response.
     *
     * @return array<mixed>
     */
    private function getResponseBody(): array
    {
        $content = (string) $this->client->getResponse()->getContent();

        /** @var array<mixed> */
        return json_decode($content, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Creates a link with the access key in the `X-RVN-Api-Key` header, and answers the response body.
     *
     * @return array<mixed>
     */
    private function createLinkWithAccessKey(string $accessKey): array
    {
        $this->client->request('POST', '/v1/link', ['url' => 'https://raven.example.com/'], server: [
            'HTTP_X_RVN_API_KEY' => $accessKey
        ]);

        return $this->getResponseBody();
    }

    public function testCreateAccessKey(): void
    {
        $this->requestAsAdmin('POST', '/v1/access-key', [
            'name' => '  Partner  ',
            'capabilities' => ['trusted_links', 'captcha_bypass'],
            'allowedOrigins' => [' https://Partner.example.com:8443/ '],
            'expiresAt' => '+1 month',
            'assistantTools' => ['get_link']
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $accessKey = $this->getResponseBody();

        self::assertSame('Partner', $accessKey['name']);
        self::assertSame(44, strlen($accessKey['key']));
        self::assertSame(['trusted_links', 'captcha_bypass'], $accessKey['capabilities']);
        self::assertSame(['https://partner.example.com:8443'], $accessKey['allowedOrigins']);
        self::assertSame(['get_link'], $accessKey['assistantTools']);
        self::assertTrue($accessKey['active']);
        self::assertNotNull($accessKey['expiresAt']);
        self::assertNull($accessKey['revokedAt']);

        $link = $this->createLinkWithAccessKey($accessKey['key']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertTrue($link['trusted']);
        self::assertSame('access_key', $link['trustedBy']);
    }

    public function testCreateAccessKeyWithInvalidData(): void
    {
        $this->requestAsAdmin('POST', '/v1/access-key', ['name' => 'Partner', 'expiresAt' => 'not a date']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('INVALID_DATE_ERROR', (string) $this->client->getResponse()->getContent());

        $this->requestAsAdmin('POST', '/v1/access-key', ['name' => 'Partner', 'capabilities' => ['trusted_links', 42]]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('INVALID_TYPE_ERROR', $this->getResponseBody()['errors']['capabilities'][0]['code']);

        $this->requestAsAdmin('POST', '/v1/access-key', [
            'name' => ' ',
            'capabilities' => ['superuser'],
            'allowedOrigins' => ['https://partner.example.com/path'],
            'expiresAt' => '+2 years',
            'assistantTools' => ['format_disk']
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $violations = $this->getResponseBody();

        self::assertSame('IS_BLANK_ERROR', $violations['errors']['name'][0]['code']);
        self::assertSame('NO_SUCH_CHOICE_ERROR', $violations['errors']['capabilities'][0]['code']);
        self::assertSame('REGEX_FAILED_ERROR', $violations['errors']['allowedOrigins[0]'][0]['code']);
        self::assertSame('NOT_IN_RANGE_ERROR', $violations['errors']['expiresAt'][0]['code']);
        self::assertSame('NO_SUCH_CHOICE_ERROR', $violations['errors']['assistantTools'][0]['code']);

        $this->requestAsAdmin('POST', '/v1/access-key', ['name' => 'Partner']);

        self::assertStringContainsString('TOO_FEW_ERROR', (string) $this->client->getResponse()->getContent());
    }
}
