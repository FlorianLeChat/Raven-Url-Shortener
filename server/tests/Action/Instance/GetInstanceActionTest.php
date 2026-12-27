<?php

declare(strict_types=1);

namespace App\Tests\Action\Instance;

use App\Tests\TestHelperTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;
use App\Infrastructure\Persistence\Fixture\InstanceSettingsFixture;

/**
 * Tests of `GET /v1/instance`: the public settings for everyone, the others for the administrator only, without
 *  their secrets.
 *
 * @author Claude
 */
final class GetInstanceActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Reads the instance with the headers given and decodes the answer.
     *
     * @param array<string, string> $server
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function getInstance(array $server = []): array
    {
        $this->client->request('GET', '/v1/instance', server: $server);

        self::assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($body);

        return $body;
    }

    public function testGetInstance(): void
    {
        $anonymous = $this->getInstance();

        self::assertTrue($anonymous['initialized']);
        self::assertSame(
            ['linkCreation' => true, 'webhooks' => true, 'mqtt' => true, 'mcp' => true, 'expiration' => true],
            $anonymous['features']
        );
        self::assertSame([
            'batchSize' => 10,
            'slugMinLength' => 1,
            'slugMaxLength' => 50,
            'expirationDays' => 365,
            'passwordFailures' => 10,
            'reportEmailDays' => 30,
            'reportDays' => 365,
            'trustDelayDays' => 30,
            'trustDays' => 365,
            'keyValidityMonths' => 3,
            'keyGraceDays' => 30,
            'statisticsDays' => 365,
            'unvisitedDays' => 365
        ], $anonymous['limits']);
        self::assertSame(['admin' => false, 'capabilities' => []], $anonymous['caller']);
        self::assertNull($anonymous['updatedAt']);
        self::assertSame($_ENV['VERSION'], $anonymous['version']);
        self::assertSame(['enabled' => false], $anonymous['captcha']);
        self::assertFalse($anonymous['analytics']['enabled']);
        self::assertSame(
            ['publisher' => '', 'contact' => '', 'host' => '', 'country' => '', 'jurisdiction' => ''],
            $anonymous['legal']
        );
        self::assertSame(
            ['hostedInEurope' => false, 'gdpr' => false, 'fullIpAddresses' => false, 'logMasking' => 'full'],
            $anonymous['privacy']
        );
        self::assertArrayNotHasKey('settings', $anonymous);

        $accessKey = $this->getInstance(['HTTP_X-RVN-Api-Key' => 'ysvT1q67SCh7h+jAqC/gbrISbIMsuCBONZL4sK8/Urs=']);

        self::assertFalse($accessKey['caller']['admin']);
        self::assertArrayNotHasKey('settings', $accessKey);
        self::assertContains('captcha_bypass', $accessKey['caller']['capabilities']);

        $admin = $this->getInstance(['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY]);

        self::assertTrue($admin['caller']['admin']);
        self::assertSame(InstanceSettingsFixture::FRONTEND_URL, $admin['settings']['frontendUrl']);
        self::assertSame(5, $admin['settings']['rateLimits']['webhook']);
        self::assertSame(InstanceSettingsFixture::OPERATOR_WEBHOOK, $admin['settings']['operatorWebhook']['url']);
        self::assertTrue($admin['settings']['operatorWebhook']['hasSecret']);
        self::assertSame(InstanceSettingsFixture::OPERATOR_BROKER, $admin['settings']['operatorMqtt']['host']);
        self::assertFalse($admin['settings']['operatorMqtt']['hasPassword']);
        self::assertFalse($admin['settings']['privateApi']['hasKey']);
        self::assertFalse($admin['settings']['smtp']['hasPassword']);
        self::assertStringNotContainsString(InstanceSettingsFixture::OPERATOR_SECRET, (string) json_encode($admin));

        $this->client->request('GET', '/v1/instance', server: [
            'HTTP_Authorization' => 'Bearer wrong_key',
            'HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9'
        ]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(
            'Cette route ne lit pas l\'en-tête HTTP « Authorization ». Retirez-le.',
            json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['message']
        );
    }
}
