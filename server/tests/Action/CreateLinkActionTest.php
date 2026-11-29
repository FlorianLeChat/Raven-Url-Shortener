<?php

namespace App\Tests\Action;

use DateTime;
use DateTimeInterface;
use App\Tests\TestHelperTrait;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `POST /v1/link`.
 */
final class CreateLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string API_KEY_PATTERN = '/^.{43}=$/';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testCreateLinkWithNoUrl(): void
    {
        $this->client->request('POST', '/v1/link');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('IS_BLANK_ERROR', $content);
    }

    public function testCreateLinkWithAuthorization(): void
    {
        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/'], server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertJsonStringEqualsJsonString(
            '{"code":400,"message":"This endpoint does not read the \\"Authorization\\" HTTP header. Please remove it."}',
            $this->client->getResponse()->getContent()
        );

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/'], server: [
            'HTTP_Authorization' => 'Bearer test_admin_api_key'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testCreateLinkWithExistingSlug(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'slug' => 'test1'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('DUPLICATE_SLUG_ERROR', $content);
    }

    public function testCreateLinkWithInvalidExpirationDate(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'expiration' => '2023-10-01T00:00:00+00:00'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('NOT_IN_RANGE_ERROR', $content);

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'expiration' => '2034-10-01T00:00:00+00:00'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'expiration' => 'not a date'
        ], server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        $violation = json_decode($content, true, flags: JSON_THROW_ON_ERROR)['errors']['expiresAt'][0];

        self::assertSame('INVALID_DATE_ERROR', $violation['code']);
        self::assertSame('Cette valeur n\'est pas une date valide.', $violation['message']);
    }

    public function testCreateLinkWithUnreachableUrl(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://' . HttpClientResponseFactory::UNREACHABLE_HOST
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('UNREACHABLE_URL_ERROR', $content);
    }

    public function testCreateLinkSuccessfully(): void
    {
        $date = new DateTime('+1 week');

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'slug' => 'custom-slug',
            'expiration' => $date->format(DateTimeInterface::RFC3339)
        ]);

        self::assertResponseIsSuccessful();
        self::assertJson($this->client->getResponse()->getContent());
    }

    public function testCreateLinkWithoutApiManagement(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/'
        ]);

        self::assertResponseIsSuccessful();

        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertNull($content['apiKey']);
    }

    public function testCreateLinkWithApiManagement(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'api-management' => 'true'
        ]);

        self::assertResponseIsSuccessful();

        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertMatchesRegularExpression(self::API_KEY_PATTERN, $content['apiKey']);

        $this->client->request('GET', '/v1/link/' . $content['id']);

        self::assertResponseIsSuccessful();
        self::assertNull(json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['apiKey']);

        $this->client->request('PATCH', '/v1/link/' . $content['id'], server: [
            'HTTP_Authorization' => 'Bearer ' . $content['apiKey']
        ], content: json_encode([
            'field' => 'slug',
            'value' => 'managed-slug'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();
        self::assertNull(json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['apiKey']);
    }

    public function testCreateLinkWithFailedUrl(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://' . HttpClientResponseFactory::NOT_FOUND_HOST . '/page'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertStringContainsString('UNREACHABLE_URL_ERROR', $content);
        self::assertStringContainsString('The specified URL is unreachable.', $content);

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://' . HttpClientResponseFactory::LARGE_PAGE_HOST . '/page'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testCreateLinkWithBlockedUrl(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://' . HttpClientResponseFactory::FORBIDDEN_HOST . '/page'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testCreateLinkWithPassword(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'slug' => 'protected-slug',
            'password' => 'password123'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('GET', '/v1/link/protected-slug');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
