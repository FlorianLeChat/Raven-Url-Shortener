<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use DateTime;
use DateTimeInterface;
use App\Tests\TestHelperTrait;
use App\Tests\Mock\MqttClientSpy;
use App\Tests\Mock\DnsRecordResolver;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link`.
 *
 * @author Florian Trayon
 */
final class CreateLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string API_KEY_PATTERN = '/^.{43}=$/';

    private const array OWNER_HEADERS = [
        'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
    ];

    /**
     * Key ending the address of a Mattermost webhook.
     *
     * @author Claude
     */
    private const string MATTERMOST_KEY = 'abcdefghijklmnopqrstuvwxy1';

    private const string RANDOM_SLUG_PATTERN = '/^[0-9a-zA-Z]{8}$/';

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

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/' . str_repeat('a', 2026)]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('TOO_LONG_ERROR', $this->client->getResponse()->getContent());
    }

    public function testTrustOfRedirectedLink(): void
    {
        $url = sprintf('https://%s/', HttpClientResponseFactory::REDIRECTING_HOST);
        $trusts = [];

        foreach ([[HttpClientResponseFactory::REDIRECTING_HOST], ['example.com']] as $domains) {
            self::changeSettings(static function (InstanceSettings $settings) use ($domains): void {
                $settings->links->trustedDomains = $domains;
            });

            $this->client->request('POST', '/v1/link', ['url' => $url]);

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

            $trusts[] = json_decode((string) $this->client->getResponse()->getContent(), true)['trusted'];
        }

        self::assertSame([false, true], $trusts);
    }

    public function testCreateLinkWithAuthorization(): void
    {
        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/'], server: self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertNull($body['options']['apiKey']);
        self::assertSame(self::LINK_WEBHOOK, $body['options']['webhook']['url']);

        $this->client->request('GET', '/v1/link/' . $body['slug'] . '/api-key/links', server: self::OWNER_HEADERS);

        self::assertStringContainsString('"total":2', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/'], server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testCreateLinkWithARefusedKey(): void
    {
        foreach (['Bearer unknown', 'Bearer ' . str_repeat('b', 43) . '='] as $authorization) {
            $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/'], server: [
                'HTTP_Authorization' => $authorization
            ]);

            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        }

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->maxLinksPerKey = 1;
        });

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/'], server: self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testCreateLinkWithARandomSlugOfTheInstance(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->randomSlugLength = 12;
        });

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/']);

        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression(
            '/"slug":"[A-Za-z0-9]{12}"/',
            (string) $this->client->getResponse()->getContent()
        );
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

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'slug' => 'a--b'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('REGEX_FAILED_ERROR', $this->client->getResponse()->getContent());
    }

    public function testCreateLinkPastTheLimitOfTheDay(): void
    {
        $create = fn (string $slug, array $server = []) => $this->client->request('POST', '/v1/link', [
            'url' => sprintf('https://www.%s.com/', $slug),
            'slug' => $slug
        ], server: $server);

        $create('paypal-login');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('RESERVED_SLUG_ERROR', (string) $this->client->getResponse()->getContent());

        for ($link = 1; $link <= 30; $link++) {
            $create('link-' . $link);

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        }

        $create('link-31');

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
        self::assertErrorBody(
            '{"code":429,"message":"Your network has already created or changed short links 30 times in the '
            . 'last 24 hours. Try again later, or ask an administrator for an access key that lifts this limit."}',
            (string) $this->client->getResponse()->getContent()
        );

        $this->client->request('PATCH', '/v1/link/test1', ['field' => 'slug', 'value' => 'renamed'], server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $create('link-31', ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testCreateLinkPastTheLimitsOfTheSite(): void
    {
        $create = function (string $address, string $url = 'https://www.example.com/', array $server = []): string {
            $this->client->request('POST', '/v1/link', ['url' => $url], server: ['REMOTE_ADDR' => $address] + $server);

            return (string) $this->client->getResponse()->getContent();
        };

        foreach (['203.0.113.1', '203.0.113.2'] as $address) {
            for ($link = 1; $link <= 10; $link++) {
                $create($address, sprintf('https://page-%d.example.com/', $link));

                self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
            }
        }

        self::assertStringContainsString('Your network has already created 10 short links to this site', $create('203.0.113.1'));
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertResponseHasHeader('Retry-After');
        self::assertStringContainsString('This site has already received 20 new short links', $create('203.0.113.3'));
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $create('203.0.113.1', 'https://www.example.net/');

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $create('203.0.113.3', server: ['HTTP_X_RVN_API_KEY' => '91NknkOqck0+Jv0/7NUBBfixUKEjPwfY4ADVG4EmJpw=']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testCreateLinkWithInvalidExpirationDate(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'options' => ['expiresAt' => '2023-10-01T00:00:00+00:00']
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);
        self::assertStringContainsString('NOT_IN_RANGE_ERROR', $content);

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'options' => ['expiresAt' => '2034-10-01T00:00:00+00:00']
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        self::assertStringStartsWith('{"code":400,"message":"An error occurred during data validation."', $content);

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'options' => ['expiresAt' => 'not a date']
        ], server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertJson($content);
        $violation = json_decode($content, true, flags: JSON_THROW_ON_ERROR)['errors']['expiresAt'][0];

        self::assertSame('INVALID_DATE_ERROR', $violation['code']);
        self::assertSame('Cette valeur n\'est pas une date valide.', $violation['message']);
    }

    public function testCreateLinkWithInvalidVisitLimit(): void
    {
        $invalidOptions = [
            'INVALID_TYPE_ERROR' => ['maxVisits' => 'many'],
            'NOT_IN_RANGE_ERROR' => ['maxVisits' => '0'],
            'NO_SUCH_CHOICE_ERROR' => ['maxVisits' => '10', 'maxVisitsAction' => 'archive'],
            'TOO_SHORT_ERROR' => ['password' => 'short'],
            'TOO_LONG_ERROR' => ['password' => str_repeat('a', 73)]
        ];

        foreach ($invalidOptions as $error => $options) {
            $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/', 'options' => $options]);

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            self::assertStringContainsString($error, $this->client->getResponse()->getContent());
        }

        $this->client->request('POST', '/v1/link', ['url' => 'https://www.google.com/', 'options' => 'none']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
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
        self::assertStringContainsString('"code":"UNREACHABLE_URL_ERROR","value":"https:', $content);
        self::assertStringContainsString('"message":"This URL could not be reached or answered with an error.', $content);
    }

    public function testCreateLinkSuccessfully(): void
    {
        $date = new DateTime('+1 week');

        $this->client->request('POST', '/v1/link', server: self::JSON_HEADERS, content: json_encode([
            'url' => 'https://www.google.com/',
            'slug' => 'custom-slug',
            'options' => [
                'expiresAt' => $date->format(DateTimeInterface::RFC3339),
                'maxVisits' => 5,
                'maxVisitsAction' => 'delete'
            ]
        ], JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();

        $options = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['options'];

        self::assertFalse($options['passwordProtected']);
        self::assertSame(0, $options['visits']);
        self::assertSame(5, $options['maxVisits']);
        self::assertSame('delete', $options['maxVisitsAction']);
    }

    public function testCreateLinkWithoutApiManagement(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/'
        ]);

        self::assertResponseIsSuccessful();

        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertNull($content['options']['apiKey']);
        self::assertMatchesRegularExpression(self::RANDOM_SLUG_PATTERN, $content['slug']);
    }

    public function testCreateLinkWithApiManagement(): void
    {
        $reminderErrors = [
            '"reminderEmail":[{"code":"API_MANAGEMENT_REQUIRED_ERROR"' => ['reminderEmail' => 'owner@example.com'],
            '"reminderEmail":[{"code":"REMINDER_UNAVAILABLE_ERROR"' => [
                'apiManagement' => true,
                'reminderEmail' => 'owner@example.com'
            ]
        ];

        foreach ($reminderErrors as $error => $options) {
            $this->client->request('POST', '/v1/link', server: self::JSON_HEADERS, content: json_encode([
                'url' => 'https://www.google.com/',
                'options' => $options
            ], JSON_THROW_ON_ERROR));

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            self::assertStringContainsString($error, $this->client->getResponse()->getContent());
        }

        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'options' => ['apiManagement' => 'true']
        ]);

        self::assertResponseIsSuccessful();

        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $apiKey = $content['options']['apiKey'];

        self::assertMatchesRegularExpression(self::API_KEY_PATTERN, $apiKey);
        self::assertNotNull($content['options']['apiKeyExpiresAt']);

        $this->client->request('GET', '/v1/link/' . $content['id']);

        self::assertResponseIsSuccessful();
        self::assertNull($this->getResponseApiKey());

        $publicOptions = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['options'];

        self::assertNull($publicOptions['apiKeyExpiresAt']);

        $this->client->request('PATCH', '/v1/link/' . $content['id'], server: [
            'HTTP_Authorization' => 'Bearer ' . $apiKey
        ] + self::JSON_HEADERS, content: json_encode([
            'field' => 'slug',
            'value' => 'managed-slug'
        ], JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();
        self::assertNull($this->getResponseApiKey());
    }

    public function testCreateLinkWithWebhook(): void
    {
        $invalidOptions = [
            '"webhookUrl":[{"code":"API_MANAGEMENT_REQUIRED_ERROR"' => ['webhookUrl' => 'https://webhook.example.com'],
            '"webhookEvents":[{"code":"NO_SUCH_CHOICE_ERROR"' => [
                'apiManagement' => true,
                'webhookEvents' => ['link.reported', ['nested']]
            ],
            '"webhookUrl":[{"code":"INVALID_URL_ERROR"' => [
                'apiManagement' => true,
                'webhookUrl' => 'http://webhook.example.com'
            ],
            '"webhookFormat":[{"code":"NO_SUCH_CHOICE_ERROR"' => [
                'apiManagement' => true,
                'webhookFormat' => 'telegram'
            ],
            'This is not the address of a Slack webhook.' => [
                'apiManagement' => true,
                'webhookUrl' => 'https://webhook.example.com',
                'webhookFormat' => 'slack'
            ],
            'ntfy refused the test message.' => [
                'apiManagement' => true,
                'webhookUrl' => 'https://webhook.example.com/raven',
                'webhookFormat' => 'ntfy'
            ],
            'Mattermost refused the test message.' => [
                'apiManagement' => true,
                'webhookUrl' => 'https://webhook.example.com/hooks/' . self::MATTERMOST_KEY,
                'webhookFormat' => 'mattermost'
            ]
        ];

        $deafHosts = [
            HttpClientResponseFactory::NO_ECHO_HOST,
            HttpClientResponseFactory::LARGE_ANSWER_HOST,
            HttpClientResponseFactory::UNREACHABLE_HOST
        ];

        foreach ($deafHosts as $host) {
            $this->client->request('POST', '/v1/link', server: self::JSON_HEADERS, content: json_encode([
                'url' => 'https://www.google.com/',
                'options' => [
                    'apiManagement' => true,
                    'webhookUrl' => 'https://' . $host . '/hook'
                ]
            ], JSON_THROW_ON_ERROR));

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            self::assertStringContainsString(
                '"webhookUrl":[{"code":"WEBHOOK_VERIFICATION_ERROR"',
                $this->client->getResponse()->getContent()
            );
        }

        foreach ($invalidOptions as $error => $options) {
            $this->client->request('POST', '/v1/link', server: self::JSON_HEADERS, content: json_encode([
                'url' => 'https://www.google.com/',
                'options' => $options
            ], JSON_THROW_ON_ERROR));

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            self::assertStringContainsString($error, $this->client->getResponse()->getContent());
        }

        $this->client->request('POST', '/v1/link', server: self::JSON_HEADERS, content: json_encode([
            'url' => 'https://www.google.com/',
            'options' => ['apiManagement' => true, 'webhookUrl' => ' https://webhook.example.com/new ']
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $webhook = $content['options']['webhook'];

        self::assertSame('https://webhook.example.com/new', $webhook['url']);
        self::assertNotContains('link.reported', $webhook['events']);
        self::assertCount(10, $webhook['events']);
        self::assertTrue($webhook['enabled']);
        self::assertMatchesRegularExpression(self::API_KEY_PATTERN, $webhook['secret']);
        self::assertSame(['link.ping'], self::getWebhookEvents('https://webhook.example.com/new'));

        $this->client->request('GET', '/v1/link/' . $content['id']);

        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertNull($content['options']['webhook']['secret']);
    }

    /**
     * Addresses of the services answering the verification, by format.
     *
     * @return array<string, array{string, string}>
     *
     * @author Claude
     */
    public static function getServices(): array
    {
        return [
            'discord' => ['discord', 'https://' . HttpClientResponseFactory::DISCORD_HOST . '/api/webhooks/1/abc'],
            'slack' => ['slack', 'https://hooks.slack.com/services/T0/B0/abc'],
            'teams' => ['teams', 'https://prod-1.logic.azure.com/workflows/abc'],
            'ntfy' => ['ntfy', 'https://' . HttpClientResponseFactory::NTFY_HOST . '/raven'],
            'mattermost' => [
                'mattermost',
                'https://' . HttpClientResponseFactory::MATTERMOST_HOST . '/hooks/' . self::MATTERMOST_KEY
            ]
        ];
    }

    #[DataProvider('getServices')]
    public function testCreateLinkWithServiceWebhook(string $format, string $url): void
    {
        $this->client->request(
            'POST',
            '/v1/link',
            server: self::JSON_HEADERS + ['HTTP_ACCEPT_LANGUAGE' => 'fr'],
            content: json_encode([
                'url' => 'https://www.google.com/',
                'options' => ['apiManagement' => true, 'webhookUrl' => $url, 'webhookFormat' => $format]
            ], JSON_THROW_ON_ERROR)
        );

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame($format, $body['options']['webhook']['format']);
        self::assertNull($body['options']['webhook']['secret']);

        /** @var HttpClientResponseFactory $factory */
        $factory = self::getContainer()->get(HttpClientResponseFactory::class);
        $pings = array_values(array_filter(
            $factory->requests,
            static fn (array $request): bool => $request['url'] === $url
        ));

        self::assertCount(1, $pings);
        self::assertStringContainsString('Lien court', $pings[0]['options']['body']);
        self::assertStringNotContainsString('X-RVN-', implode("\n", $pings[0]['options']['headers']));
    }

    public function testCreateLinkWithMqttBroker(): void
    {
        $managed = ['apiManagement' => true, 'mqttTopic' => 'home/raven'];
        $verificationError = '"mqttUrl":[{"code":"MQTT_VERIFICATION_ERROR"';
        $invalidOptions = [
            ['API_MANAGEMENT_REQUIRED_ERROR', ['mqttUrl' => 'mqtts://broker.example.com']],
            ['"mqttEvents":[{"code":"NO_SUCH_CHOICE_ERROR"', ['mqttEvents' => ['link.ping']] + $managed],
            [
                '"mqttUrl":[{"code":"INVALID_URL_ERROR"',
                ['mqttUrl' => 'mqtt://broker.example.com'] + $managed
            ],
            ['"mqttTopic":[{"code":"REGEX_FAILED_ERROR"', [
                'apiManagement' => true,
                'mqttUrl' => 'mqtts://broker.example.com',
                'mqttTopic' => 'home/#'
            ]],
            [
                'The broker must listen on port 8883 or 443.',
                ['mqttUrl' => 'mqtts://broker.example.com:1883'] + $managed
            ],
            [$verificationError, ['mqttUrl' => 'mqtts://' . DnsRecordResolver::PRIVATE_HOST] + $managed],
            [$verificationError, ['mqttUrl' => 'mqtts://' . MqttClientSpy::UNREACHABLE_HOST] + $managed]
        ];

        foreach ($invalidOptions as [$error, $options]) {
            $this->client->request('POST', '/v1/link', server: self::JSON_HEADERS, content: json_encode([
                'url' => 'https://www.google.com/',
                'options' => $options
            ], JSON_THROW_ON_ERROR));

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            self::assertStringContainsString($error, $this->client->getResponse()->getContent());
        }

        $this->client->request('POST', '/v1/link', server: self::JSON_HEADERS, content: json_encode([
            'url' => 'https://www.google.com/',
            'options' => [
                'mqttUrl' => 'mqtts://new-broker.example.com:443',
                'mqttPassword' => 'secret'
            ] + $managed
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $broker = $content['options']['mqtt'];

        self::assertSame('mqtts://new-broker.example.com:443', $broker['url']);
        self::assertSame('home/raven', $broker['topic']);
        self::assertNull($broker['username']);
        self::assertCount(10, $broker['events']);
        self::assertArrayNotHasKey('password', $broker);
        self::assertSame(['home/raven/ping'], self::getMqttTopics('new-broker.example.com'));
    }

    /**
     * Reads the API key of the link in the last response.
     */
    private function getResponseApiKey(): ?string
    {
        $content = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return $content['options']['apiKey'];
    }

    public function testCreateLinkWithShortenerUrl(): void
    {
        $this->client->request('POST', '/v1/link', ['url' => 'http://WWW.raven.example.org/shortener/redirect/test1']);

        self::assertResponseStatusCodeSame(Response::HTTP_I_AM_A_TEAPOT);
        self::assertErrorBody(
            '{"code":418,"message":"This URL leads back to the shortener.'
                . ' A short link cannot point to the shortener or to one of its own links."}',
            $this->client->getResponse()->getContent()
        );

        $this->client->request(
            'POST',
            '/v1/link',
            ['url' => 'https://api.raven.test/v1/link/test1'],
            server: ['HTTP_HOST' => 'api.raven.test']
        );

        self::assertResponseStatusCodeSame(Response::HTTP_I_AM_A_TEAPOT);
    }

    public function testCreateLinkWithFailedUrl(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://' . HttpClientResponseFactory::NOT_FOUND_HOST . '/page'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = $this->client->getResponse()->getContent();

        self::assertStringContainsString('UNREACHABLE_URL_ERROR', $content);
        self::assertStringContainsString('This URL could not be reached or answered with an error.', $content);
    }

    public function testCreateLinkWithBlockedUrl(): void
    {
        $body = ['url' => 'https://' . HttpClientResponseFactory::FORBIDDEN_HOST . '/page'];

        $this->client->request('POST', '/v1/link', $body);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('UNREACHABLE_URL_ERROR', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/v1/link', $body, server: [
            'HTTP_X_RVN_API_KEY' => 'ysvT1q67SCh7h+jAqC/gbrISbIMsuCBONZL4sK8/Urs='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testCreateLinkWithPassword(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://www.google.com/',
            'slug' => 'protected-slug',
            'options' => ['password' => 'password123']
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('GET', '/v1/link/protected-slug');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    /**
     * PostgreSQL refuses a NUL character in a text column, and so does bcrypt in a password.
     */
    public function testCreateLinkWithNulCharacters(): void
    {
        $this->client->request('POST', '/v1/link', [
            'url' => 'https://example.com',
            'options' => ['password' => "secret\x00123"]
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            '"password":[{"code":"REGEX_FAILED_ERROR","value":""',
            (string) $this->client->getResponse()->getContent()
        );

        $this->client->jsonRequest('POST', '/v1/link', [
            'url' => 'https://example.com',
            'options' => [
                'apiManagement' => true,
                'mqttUrl' => 'mqtts://' . self::LINK_BROKER,
                'mqttTopic' => 'home/raven',
                'mqttUsername' => "raven\x00"
            ]
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            '"mqttUsername":[{"code":"REGEX_FAILED_ERROR"',
            (string) $this->client->getResponse()->getContent()
        );
    }
}
