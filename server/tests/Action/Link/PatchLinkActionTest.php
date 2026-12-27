<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `PATCH /v1/link/{id|slug}`.
 *
 * @author Florian Trayon
 */
final class PatchLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testTrustOfRedirectedLink(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->trustedDomains = [HttpClientResponseFactory::REDIRECTING_HOST];
        });

        $this->patchField('url', sprintf('https://%s/', HttpClientResponseFactory::REDIRECTING_HOST));

        self::assertStringContainsString('"trusted":false', (string) $this->client->getResponse()->getContent());
    }

    public function testPatchLinkWithMissingApiKey(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":401,"message":"The key is missing. Send it in the \"Authorization\" HTTP header."}', $content);
    }

    public function testPatchLinkWithInvalidApiKey(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'TEST'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This key is not valid. Check it and try again."}', $content);
    }

    public function testPatchDisabledLink(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d0', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This short link was disabled by its owner or by an administrator."}', $content);
    }

    public function testPatchReportedLink(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d5', server: [
            'HTTP_Authorization' => 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertErrorBody('{"code":403,"message":"This short link was reported and is waiting for an administrator to review it. It cannot be reached until then."}', $content);
    }

    public function testPatchLinkWithInvalidData(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'url',
            'value' => 'invalid_url'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('INVALID_URL_ERROR', $content);

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'url',
            'value' => 'https://raven.example.org/shortener/test1'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_I_AM_A_TEAPOT);

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'expiresAt',
            'value' => 'not a date'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('INVALID_DATE_ERROR', $this->client->getResponse()->getContent());

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'maxVisits',
            'value' => 'many'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('INVALID_TYPE_ERROR', $this->client->getResponse()->getContent());

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'password',
            'value' => 'short'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            '"password":[{"code":"TOO_SHORT_ERROR","value":"","message":"This value is too short. It should have 8 characters or more."}]',
            $this->client->getResponse()->getContent()
        );
    }

    public function testPatchLinkWithDuplicatedSlug(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'slug',
            'value' => 'test1'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('DUPLICATE_SLUG_ERROR', $content);
    }

    public function testPatchUrlPastTheLimitOfTheDay(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->perClient = 10;
        });

        for ($change = 1; $change <= 10; $change++) {
            $this->patchField('url', sprintf('https://www.site-%d.com/', $change));
        }

        $this->client->request('PATCH', '/v1/link/test1', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: '{"field":"url","value":"https://www.site-11.com/"}');

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertStringContainsString(
            'Your network has already created or changed short links 10 times',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testPatchLinkWithValidData(): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=',
            'HTTP_X_RVN_API_KEY' => '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'url',
            'value' => 'https://raven.example.com/'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertStringContainsString('"trusted":true,"trustedBy":"access_key"', $this->client->getResponse()->getContent());
        self::assertSame(['link.updated', 'link.trusted'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['fields' => ['url']], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);
        self::assertCount(1, self::getUrlChecks('https://raven.example.com/'));

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'maxVisits',
            'value' => '10'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(10, $this->getResponseOptions()['maxVisits']);
        self::assertCount(0, self::getUrlChecks('https://raven.example.com/'));

        $this->patchField('expiresAt', '+1 month');
        $this->patchField('password', 'a long passphrase');

        self::assertTrue($this->getResponseOptions()['passwordProtected']);
        self::assertNotNull($this->getResponseOptions()['expiresAt']);

        foreach (['maxVisits', 'expiresAt', 'password'] as $field) {
            $this->patchField($field, ' ');
        }

        $options = $this->getResponseOptions();

        self::assertNull($options['maxVisits']);
        self::assertNull($options['expiresAt']);
        self::assertFalse($options['passwordProtected']);

        $this->patchField('reminderEmail', '');

        self::assertNull($this->getResponseOptions()['reminder']);
        self::assertSame(['fields' => ['options.reminder']], self::getWebhookRequests(self::OPERATOR_WEBHOOK)[0]['body']['data']);

        $this->client->request('PATCH', '/v1/link/test1', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ] + self::JSON_HEADERS, content: json_encode(['field' => 'reminderEmail', 'value' => 'owner@example.com'], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('REMINDER_UNAVAILABLE_ERROR', $this->client->getResponse()->getContent());

        $this->client->request('PATCH', '/v1/link/test4', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ] + self::JSON_HEADERS, content: json_encode(['field' => 'reminderEmail', 'value' => ''], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('has no management key', $this->client->getResponse()->getContent());

        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=',
            'HTTP_X_RVN_API_KEY' => '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw='
        ] + self::JSON_HEADERS, content: json_encode(['field' => 'enabled', 'value' => 'false'], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            'field cannot be updated on its own. Use one of: url, slug',
            (string) $this->client->getResponse()->getContent()
        );
    }

    /**
     * Patches a field of the `test1` link with its API key and expects the update to succeed.
     */
    private function patchField(string $field, string $value): void
    {
        $this->client->request('PATCH', '/v1/link/0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=',
            'HTTP_X_RVN_API_KEY' => '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw='
        ] + self::JSON_HEADERS, content: json_encode(['field' => $field, 'value' => $value], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Requests the container sent to `$url` during the last request, such as the check of a target URL.
     *
     * @return array<int, array{method: string, url: string, options: array<string, mixed>}>
     */
    private static function getUrlChecks(string $url): array
    {
        /** @var HttpClientResponseFactory $factory */
        $factory = self::getContainer()->get(HttpClientResponseFactory::class);

        return array_values(array_filter(
            $factory->requests,
            static fn (array $request): bool => $request['url'] === $url
        ));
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
}
