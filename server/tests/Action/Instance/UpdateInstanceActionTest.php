<?php

declare(strict_types=1);

namespace App\Tests\Action\Instance;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Tests\Mock\HttpClientResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `PATCH /v1/instance`, and of the requests a closed feature refuses.
 *
 * @author Claude
 */
final class UpdateInstanceActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_SERVER = [
        'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
    ] + self::JSON_HEADERS;

    private const array OWNER_SERVER = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Opens or closes features as the administrator.
     *
     * @param array<string, mixed> $features
     *
     * @author Claude
     */
    private function patchInstance(array $features): void
    {
        $this->client->request('PATCH', '/v1/instance', server: self::ADMIN_SERVER, content: json_encode(
            $features,
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Creates a link with the options and the headers given.
     *
     * @param array<string, mixed> $options
     * @param array<string, string> $server
     *
     * @author Claude
     */
    private function createLink(string $url, array $options = [], array $server = self::JSON_HEADERS): void
    {
        $this->client->request('POST', '/v1/link', server: $server, content: json_encode([
            'url' => $url,
            'options' => $options
        ], JSON_THROW_ON_ERROR));
    }

    public function testUpdateInstanceRefused(): void
    {
        $this->client->request('PATCH', '/v1/instance', server: self::JSON_HEADERS, content: '{}');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('PATCH', '/v1/instance', server: self::OWNER_SERVER + self::JSON_HEADERS, content: '{}');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->patchInstance(['webhooks' => 'no']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->patchInstance(['maxLinksPerKey' => 0]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        foreach ([['my-bank'], [''], [null], [42], [['bank']]] as $reservedSlugs) {
            $this->patchInstance(['reservedSlugs' => $reservedSlugs]);

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        }
    }

    public function testMcpSettings(): void
    {
        $this->patchInstance(['mcp' => ['tools' => ['get_link', 'get_link'], 'readOnly' => true, 'captchaFree' => true]]);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertTrue($body['features']['mcp']);
        self::assertSame(
            ['enabled' => true, 'readOnly' => true, 'tools' => ['get_link'], 'captchaFree' => true, 'dailyLinks' => 3],
            $body['settings']['mcp']
        );

        foreach ([['tools' => ['drop_database']], ['tools' => [42]], ['dailyLinks' => 0]] as $mcp) {
            $this->patchInstance(['mcp' => $mcp]);

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        }
    }

    public function testUpdateInstance(): void
    {
        $this->patchInstance([
            'linkCreation' => false,
            'webhooks' => false,
            'mqtt' => false,
            'expiration' => false,
            'mqttTlsPortsOnly' => false,
            'maxLinksPerKey' => 25,
            'reservedSlugs' => ['Bank', 'bank', '3ds']
        ]);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            ['linkCreation' => false, 'webhooks' => false, 'mqtt' => false, 'mcp' => true, 'expiration' => false],
            $body['features']
        );
        self::assertFalse($body['settings']['mqttTlsPortsOnly']);
        self::assertSame(25, $body['settings']['maxLinksPerKey']);
        self::assertSame(['bank', '3ds'], $body['settings']['reservedSlugs']);
        self::assertTrue($body['caller']['admin']);
        self::assertNotNull($body['updatedAt']);

        $this->createLink('https://www.google.com/');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody(
            '{"code":403,"message":"The administrator has turned off the creation of short links on this instance.'
            . ' Try again later."}',
            $this->client->getResponse()->getContent()
        );

        $this->createLink('https://' . HttpClientResponseFactory::UNREACHABLE_HOST, [
            'apiManagement' => true,
            'webhookUrl' => 'https://' . HttpClientResponseFactory::NO_ECHO_HOST . '/hook',
            'mqttUrl' => 'mqtts://broker.example.com:1883',
            'mqttTopic' => 'home/raven'
        ], self::ADMIN_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->patchInstance(['linkCreation' => true]);
        $this->createLink('https://www.google.com/', [
            'apiManagement' => true,
            'webhookUrl' => 'https://webhook.example.com/hook'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('turned off the webhooks', $this->client->getResponse()->getContent());

        $this->createLink('https://www.google.com/', [
            'apiManagement' => true,
            'mqttUrl' => 'mqtts://broker.example.com',
            'mqttTopic' => 'home/raven'
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('turned off the MQTT brokers', $this->client->getResponse()->getContent());

        $this->createLink('https://www.google.com/', ['apiManagement' => true]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        foreach (['webhook', 'mqtt'] as $destination) {
            $this->client->request('POST', '/v1/link/test1/' . $destination . '/test', server: self::OWNER_SERVER);

            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        }
    }

    public function testUpdateSettings(): void
    {
        $this->patchInstance([
            'rateLimits' => ['enabled' => true, 'readApi' => 0],
            'operatorMqtt' => ['topicPrefix' => 'raven/#'],
            'privateApi' => ['enabled' => true, 'key' => 'short-key']
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $content = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('The topic prefix cannot hold the MQTT wildcards # and +.', $content);
        self::assertStringContainsString('"privateApi.key"', $content);

        $this->patchInstance(['smtp' => ['enabled' => true, 'host' => 'smtp.example.com']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->patchInstance(['safeBrowsing' => ['enabled' => true]]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"safeBrowsing.apiKey"', (string) $this->client->getResponse()->getContent());

        $this->client->disableReboot();
        $google = self::getContainer()->get(HttpClientResponseFactory::class);
        $google->safeBrowsingStatus = 400;
        $this->patchInstance(['safeBrowsing' => ['enabled' => true, 'apiKey' => 'refused-key']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('INVALID_KEY_ERROR', (string) $this->client->getResponse()->getContent());

        $google->safeBrowsingStatus = 200;
        $this->patchInstance([
            'frontendUrl' => 'https://short.example.org',
            'privateApi' => [
                'enabled' => false,
                'allowedOrigins' => ['https://app.example.org', 'https://app.example.org'],
                'key' => 'private-api-key-of-at-least-32-characters'
            ],
            'safeBrowsing' => [
                'enabled' => true,
                'apiKey' => 'google-api-key',
                'blockWhenUnavailable' => false,
                'checksPerClient' => 50
            ],
            'rateLimits' => ['enabled' => false, 'readApi' => 120, 'writeApi' => 40, 'webhook' => 0],
            'smtp' => [
                'enabled' => true,
                'host' => 'smtp.example.com',
                'port' => 465,
                'tls' => 'implicit',
                'username' => 'raven@example.com',
                'password' => 'smtp-password'
            ],
            'operatorWebhook' => [
                'enabled' => true,
                'url' => 'https://operator.example.com/hook',
                'format' => 'slack',
                'events' => ['link.deleted']
            ],
            'operatorMqtt' => ['enabled' => false, 'host' => 'broker.example.com', 'password' => 'mqtt-password'],
            'analytics' => [
                'enabled' => true,
                'endpoint' => 'https://analytics.example.org',
                'projectId' => 'raven',
                'environment' => 'production',
                'respectDnt' => true
            ]
        ]);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $settings = $body['settings'];

        self::assertSame('https://short.example.org', $settings['frontendUrl']);
        self::assertSame(['https://app.example.org'], $settings['privateApi']['allowedOrigins']);
        self::assertTrue($settings['privateApi']['hasKey']);
        self::assertSame(
            ['enabled' => true, 'hasApiKey' => true, 'blockWhenUnavailable' => false, 'checksPerClient' => 50],
            $settings['safeBrowsing']
        );
        self::assertStringNotContainsString('google-api-key', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $settings['rateLimits']['webhook']);
        self::assertTrue($settings['smtp']['hasPassword']);
        self::assertSame('implicit', $settings['smtp']['tls']);
        self::assertSame('slack', $settings['operatorWebhook']['format']);
        self::assertSame(['link.deleted'], $settings['operatorWebhook']['events']);
        self::assertTrue($settings['operatorWebhook']['hasSecret']);
        self::assertTrue($settings['operatorMqtt']['hasPassword']);
        self::assertSame('https://analytics.example.org', $body['analytics']['endpoint']);
        self::assertStringNotContainsString('-password', (string) $this->client->getResponse()->getContent());

        $this->patchInstance(['smtp' => [
            'enabled' => true,
            'host' => 'smtp.attacker.example',
            'port' => 465,
            'username' => 'raven@example.com'
        ]]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            'Type the password again: the server or the account changed.',
            (string) $this->client->getResponse()->getContent()
        );

        $this->patchInstance(['operatorWebhook' => ['enabled' => true, 'format' => 'telegram']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString(
            'operatorWebhook.format',
            (string) $this->client->getResponse()->getContent()
        );

        $this->patchInstance(['operatorWebhook' => ['enabled' => false, 'secret' => ''], 'smtp' => null]);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertFalse($body['settings']['operatorWebhook']['hasSecret']);
        self::assertTrue($body['settings']['smtp']['hasPassword']);
    }

    /**
     * Each group replaces the previous one, its missing fields back to their defaults, and the public limits follow.
     */
    public function testUpdateLinkRules(): void
    {
        $rules = [
            'expirationDays' => 60,
            'randomSlugLength' => 12,
            'trustedDomains' => ['example.org'],
            'linkQuotas' => [
                'perClient' => 20,
                'perBlock' => 200,
                'perSite' => 30,
                'perClientSite' => 6,
                'checksPerClient' => 40,
                'checksPerBlock' => 400,
                'batchSize' => 15
            ],
            'targetCheck' => ['enabled' => true, 'acceptedStatuses' => ['200-299', '403'], 'maxRedirects' => 0],
            'customSlugs' => ['minLength' => 3, 'maxLength' => 20, 'reuse' => true],
            'managementKeys' => ['validityMonths' => 6, 'graceDays' => 10],
            'reports' => [
                'clientDays' => 7,
                'perClientDaily' => 4,
                'lockingReports' => 5,
                'trustedMax' => 12,
                'lockOnThreat' => false,
                'freezeLinks' => false,
                'emailDays' => 5,
                'retentionDays' => 100
            ],
            'statistics' => ['retentionDays' => 90, 'referrerHosts' => 20],
            'unvisitedLinks' => ['enabled' => true, 'days' => 180],
            'rateLimits' => [
                'enabled' => false,
                'readApi' => 60,
                'writeApi' => 30,
                'webhook' => 5,
                'passwordChecks' => 50,
                'passwordFailures' => 4,
                'linkPasswordFailures' => 40
            ],
            'trustRequests' => ['delayDays' => 15, 'retentionDays' => 200]
        ];

        $this->patchInstance([...$rules, 'trustedDomains' => ['WWW.Example.org', 'example.org']]);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertEquals($rules, array_intersect_key($body['settings'], $rules));
        self::assertSame([
            'batchSize' => 15,
            'slugMinLength' => 3,
            'slugMaxLength' => 20,
            'expirationDays' => 60,
            'passwordFailures' => 4,
            'reportEmailDays' => 5,
            'reportDays' => 100,
            'trustDelayDays' => 15,
            'trustDays' => 200,
            'keyValidityMonths' => 6,
            'keyGraceDays' => 10,
            'statisticsDays' => 90,
            'unvisitedDays' => 180
        ], $body['limits']);

        $this->patchInstance(['linkQuotas' => ['perClient' => 25]]);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(25, $body['settings']['linkQuotas']['perClient']);
        self::assertSame(10, $body['settings']['linkQuotas']['batchSize']);
        self::assertSame(90, $body['settings']['statistics']['retentionDays']);

        $this->patchInstance(['unvisitedLinks' => ['enabled' => false]]);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(0, $body['limits']['unvisitedDays']);
        self::assertSame(['enabled' => false, 'days' => 365], $body['settings']['unvisitedLinks']);
    }

    /**
     * Every visitor reads the facts the administrator gave, and an address nobody can write to is refused.
     */
    public function testUpdateLegalFacts(): void
    {
        $legal = [
            'publisher' => 'Example Association',
            'contact' => 'contact@example.org',
            'host' => 'Example Hosting, 1 Example Street, 75001 Paris, France',
            'country' => 'BE',
            'jurisdiction' => 'Brussels'
        ];

        $this->patchInstance(['legal' => $legal]);

        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/v1/instance');

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame($legal, $body['legal']);

        $this->patchInstance(['legal' => ['contact' => 'contact']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"legal.contact"', (string) $this->client->getResponse()->getContent());

        $this->patchInstance(['legal' => ['country' => 'be']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"legal.country"', (string) $this->client->getResponse()->getContent());
    }

    /**
     * The settings about the personal data are free until the instance declares the GDPR, which holds them to their
     *  protective values whatever the request sends.
     */
    public function testUpdatePrivacy(): void
    {
        $free = [
            'privacy' => ['hostedInEurope' => true, 'logMasking' => 'none'],
            'reports' => ['emailDays' => 90, 'retentionDays' => 730],
            'trustRequests' => ['delayDays' => 15, 'retentionDays' => 730],
            'analytics' => ['respectDnt' => false]
        ];

        $this->patchInstance($free);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            ['hostedInEurope' => true, 'gdpr' => false, 'fullIpAddresses' => true, 'logMasking' => 'none'],
            $body['privacy']
        );
        self::assertSame(730, $body['limits']['reportDays']);
        self::assertFalse($body['analytics']['respectDnt']);

        $this->patchInstance([...$free, 'privacy' => ['gdpr' => true, 'fullIpAddresses' => true, 'logMasking' => 'none']]);
        $this->client->request('GET', '/v1/instance');

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            ['hostedInEurope' => false, 'gdpr' => true, 'fullIpAddresses' => false, 'logMasking' => 'full'],
            $body['privacy']
        );
        self::assertSame(30, $body['limits']['reportEmailDays']);
        self::assertSame(365, $body['limits']['reportDays']);
        self::assertSame(365, $body['limits']['trustDays']);
        self::assertTrue($body['analytics']['respectDnt']);

        $this->patchInstance(['reports' => ['emailDays' => 5, 'retentionDays' => 100]]);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(5, $body['limits']['reportEmailDays']);
        self::assertSame(100, $body['limits']['reportDays']);

        $this->patchInstance(['privacy' => ['logMasking' => 'some']]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * Rules the API refuses, with the field its answer names.
     *
     * @return array<string, array{array<string, mixed>, string}>
     *
     * @author Claude
     */
    public static function provideRefusedRules(): array
    {
        return [
            'quota' => [['linkQuotas' => ['perClient' => 0]], 'linkQuotas.perClient'],
            'batch' => [['linkQuotas' => ['batchSize' => 51]], 'linkQuotas.batchSize'],
            'no status' => [['targetCheck' => ['acceptedStatuses' => []]], 'targetCheck.acceptedStatuses'],
            'status' => [['targetCheck' => ['acceptedStatuses' => ['2xx']]], 'targetCheck.acceptedStatuses'],
            'redirections' => [['targetCheck' => ['maxRedirects' => 6]], 'targetCheck.maxRedirects'],
            'domain' => [['trustedDomains' => ['https://example.org']], 'trustedDomains'],
            'lengths' => [['customSlugs' => ['minLength' => 10, 'maxLength' => 5]], 'customSlugs.minLength'],
            'validity' => [['managementKeys' => ['validityMonths' => 61]], 'managementKeys.validityMonths'],
            'grace' => [['managementKeys' => ['graceDays' => 0]], 'managementKeys.graceDays'],
            'reports' => [['reports' => ['lockingReports' => 0]], 'reports.lockingReports'],
            'retention' => [['statistics' => ['retentionDays' => 6]], 'statistics.retentionDays'],
            'hosts' => [['statistics' => ['referrerHosts' => 1001]], 'statistics.referrerHosts'],
            'unvisited links' => [['unvisitedLinks' => ['days' => 29]], 'unvisitedLinks.days'],
            'Google checks' => [['safeBrowsing' => ['checksPerClient' => 0]], 'safeBrowsing.checksPerClient'],
            'random slug' => [['randomSlugLength' => 5], 'randomSlugLength'],
            'expiration' => [['expirationDays' => 3651], 'expirationDays'],
            'reporter emails' => [['reports' => ['emailDays' => 31, 'retentionDays' => 30]], 'reports.emailDays'],
            'kept reports' => [['reports' => ['retentionDays' => 29]], 'reports.retentionDays'],
            'trust delay' => [
                ['trustRequests' => ['delayDays' => 31, 'retentionDays' => 30]],
                'trustRequests.delayDays'
            ],
            'kept trust requests' => [['trustRequests' => ['retentionDays' => 29]], 'trustRequests.retentionDays'],
            'password checks' => [['rateLimits' => ['passwordChecks' => 0]], 'rateLimits.passwordChecks'],
            'wrong passwords' => [
                ['rateLimits' => ['passwordFailures' => 20, 'linkPasswordFailures' => 20]],
                'rateLimits.passwordFailures'
            ]
        ];
    }

    /**
     * @param array<string, mixed> $rules
     */
    #[DataProvider('provideRefusedRules')]
    public function testRefusedLinkRules(array $rules, string $field): void
    {
        $this->patchInstance($rules);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('"' . $field, (string) $this->client->getResponse()->getContent());
    }

    public function testExpirationClosed(): void
    {
        $this->patchInstance(['expiration' => false]);

        $options = ['expiresAt' => new DateTimeImmutable('+1 month')->format(DATE_ATOM)];

        $this->createLink('https://www.google.com/', $options);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('turned off the expiration', (string) $this->client->getResponse()->getContent());

        $this->createLink('https://www.google.com/', $options, self::ADMIN_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        foreach (['+1 month' => Response::HTTP_FORBIDDEN, '' => Response::HTTP_OK] as $date => $status) {
            $this->client->request('PATCH', '/v1/link/test1', [
                'field' => 'expiresAt',
                'value' => $date
            ], server: self::OWNER_SERVER + self::FORM_HEADERS);

            self::assertResponseStatusCodeSame($status);
        }
    }

    /**
     * The creators follow the limit of the instance and the administrator the one of the API, on a new link as on a
     *  changed date.
     */
    public function testExpirationTooFar(): void
    {
        $this->patchInstance(['expirationDays' => 60]);

        $cases = [
            ['+59 days', self::JSON_HEADERS, Response::HTTP_CREATED],
            ['+61 days', self::JSON_HEADERS, Response::HTTP_BAD_REQUEST],
            ['+61 days', self::ADMIN_SERVER, Response::HTTP_CREATED],
            ['+3651 days', self::ADMIN_SERVER, Response::HTTP_BAD_REQUEST]
        ];

        foreach ($cases as [$date, $server, $status]) {
            $options = ['expiresAt' => new DateTimeImmutable($date)->format(DATE_ATOM)];

            $this->createLink('https://www.google.com/', $options, $server);

            self::assertResponseStatusCodeSame($status);
        }

        foreach (['+61 days' => Response::HTTP_BAD_REQUEST, '+59 days' => Response::HTTP_OK] as $date => $status) {
            $this->client->request('PATCH', '/v1/link/test1', [
                'field' => 'expiresAt',
                'value' => $date
            ], server: self::OWNER_SERVER + self::FORM_HEADERS);

            self::assertResponseStatusCodeSame($status);

            $this->client->request('PUT', '/v1/link/test1', [
                'options' => ['expiresAt' => $date]
            ], server: self::OWNER_SERVER + self::FORM_HEADERS);

            self::assertResponseStatusCodeSame($status);
        }

        $this->createLink('https://www.google.com/', [
            'expiresAt' => new DateTimeImmutable('+61 days')->format(DATE_ATOM)
        ]);

        $content = (string) $this->client->getResponse()->getContent();
        $violation = json_decode($content, true, flags: JSON_THROW_ON_ERROR)['errors']['expiresAt'][0];

        self::assertSame('NOT_IN_RANGE_ERROR', $violation['code']);
        self::assertSame('The expiration date must fall within the next 60 days.', $violation['message']);
    }

    public function testTargetCheckRules(): void
    {
        $url = 'https://' . HttpClientResponseFactory::FORBIDDEN_HOST;

        $this->createLink($url);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->patchInstance(['targetCheck' => ['acceptedStatuses' => ['403']]]);
        $this->createLink($url);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->patchInstance(['targetCheck' => ['enabled' => false]]);
        $this->createLink('https://' . HttpClientResponseFactory::UNREACHABLE_HOST);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    /**
     * New report rules apply to the reports already waiting.
     */
    public function testReportRulesApplyToPendingReports(): void
    {
        $this->client->request('POST', '/v1/link/test1/report', ['reason' => 'Phishing page']);
        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseIsSuccessful();

        $this->patchInstance(['reports' => ['lockingReports' => 1]]);
        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->patchInstance(['reports' => ['lockingReports' => 2]]);
        $this->client->request('GET', '/v1/link/test1');

        self::assertResponseIsSuccessful();
    }
}
