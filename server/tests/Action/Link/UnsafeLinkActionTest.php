<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Http\SafeBrowsingThreatChecker;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of the Google Safe Browsing check of a target URL, when a link is created or its URL changes.
 *
 * @author Claude
 */
final class UnsafeLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string SUSPECTED_URL = 'https://' . HttpClientResponseFactory::SUSPECTED_HOST . '/login';

    private const array OWNER_HEADERS = [
        'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
    ] + self::FORM_HEADERS;

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Makes Google Safe Browsing answer the status to the next request.
     *
     * @author Claude
     */
    private function answerWith(int $status): void
    {
        $this->client->disableReboot();

        self::getContainer()->get(HttpClientResponseFactory::class)->safeBrowsingStatus = $status;
    }

    public function testCheckOff(): void
    {
        $this->client->request('POST', '/v1/link', ['url' => self::SUSPECTED_URL]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testSuspectedUrl(): void
    {
        self::changeSafeBrowsing();

        $this->client->request('POST', '/v1/link', ['url' => self::SUSPECTED_URL]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('UNSAFE_URL_ERROR', $body['errors']['url'][0]['code']);
        self::assertSame(
            'This URL may be dangerous: Google Safe Browsing suspects it of phishing.',
            $body['errors']['url'][0]['message']
        );

        $requests = self::getContainer()->get(HttpClientResponseFactory::class)->requests;
        $check = $requests[array_key_last($requests)];

        self::assertSame(SafeBrowsingThreatChecker::ENDPOINT, $check['url']);
        self::assertContains('X-Goog-Api-Key: google-api-key', $check['options']['headers']);

        $this->client->request('PATCH', '/v1/link/test1', [
            'field' => 'url',
            'value' => self::SUSPECTED_URL
        ], server: self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.example.com/']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('POST', '/v1/link', ['url' => self::SUSPECTED_URL], server: self::ADMIN_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testRedirectionToSuspectedUrl(): void
    {
        self::changeSafeBrowsing();

        $this->client->request('POST', '/v1/link', [
            'url' => sprintf('https://%s/', HttpClientResponseFactory::REDIRECTING_HOST)
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('UNSAFE_URL_ERROR', (string) $this->client->getResponse()->getContent());
    }

    public function testPauseAfterOutages(): void
    {
        self::changeSafeBrowsing();
        $this->answerWith(Response::HTTP_BAD_REQUEST);

        $factory = self::getContainer()->get(HttpClientResponseFactory::class);
        $create = fn () => $this->client->request('POST', '/v1/link', ['url' => 'https://www.example.com/']);
        $countChecks = static fn (): int => count(array_keys(
            array_column($factory->requests, 'url'),
            SafeBrowsingThreatChecker::ENDPOINT,
            true
        ));

        for ($index = 0; $index < 4; $index++) {
            $create();
        }

        self::assertSame(4, $countChecks());

        $this->answerWith(Response::HTTP_TOO_MANY_REQUESTS);

        for ($index = 0; $index < 5; $index++) {
            $create();

            self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        }

        self::assertSame(7, $countChecks());

        self::changeSafeBrowsing(blockWhenUnavailable: false);
        $create();

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame(7, $countChecks());
    }

    public function testTooManyChecks(): void
    {
        self::changeSafeBrowsing(blockWhenUnavailable: false);
        self::getContainer()->get('limiter.threat_check')->create('127.0.0.1')->consume(200);

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.example.com/']);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
        self::assertErrorBody(
            '{"code":429,"message":"Your network has sent too many addresses to check today. Try again later."}',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testCheckUnavailable(): void
    {
        self::changeSafeBrowsing();

        foreach ([Response::HTTP_BAD_REQUEST, Response::HTTP_SERVICE_UNAVAILABLE] as $status) {
            $this->answerWith($status);
            $this->client->request('POST', '/v1/link', ['url' => 'https://www.example.com/']);

            self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
            self::assertErrorBody(
                '{"code":503,"message":"This URL cannot be checked for threats right now. Try again later."}',
                (string) $this->client->getResponse()->getContent()
            );
        }

        self::changeSafeBrowsing(blockWhenUnavailable: false);
        $this->client->request('POST', '/v1/link', ['url' => self::SUSPECTED_URL]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }
}
