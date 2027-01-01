<?php

declare(strict_types=1);

namespace App\Tests\Action\Captcha;

use App\Tests\TestHelperTrait;
use App\Domain\Shared\SecretKey;
use Symfony\Component\HttpFoundation\Response;
use App\Infrastructure\Security\CaptchaVerifier;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `GET /v2/captcha`, before and after the administrator turns the CAPTCHA on: the API
 *  draws the key signing the challenges and ignores the one a body sends.
 */
final class V2GetCaptchaChallengeActionTest extends WebTestCase
{
    use TestHelperTrait;

    public function testChallenge(): void
    {
        $client = self::createClient();

        self::loadFixtures($client->getKernel()->getProjectDir());

        $client->request('GET', '/v2/captcha');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $client->request('PATCH', '/v1/instance', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ] + self::JSON_HEADERS, content: '{"captcha":{"enabled":true,"hmacKey":"chosen-by-the-client"}}');

        /** @var InstanceSettingsRepository $repository */
        $repository = self::getContainer()->get(InstanceSettingsRepository::class);
        $hmacKey = (string) $repository->get()->captcha->hmacKey;

        self::assertResponseIsSuccessful();
        self::assertTrue(SecretKey::isWellFormed($hmacKey));

        $client->request('GET', '/v2/captcha');

        $response = $client->getResponse();
        $content = (string) $response->getContent();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertJson($content);
        self::assertStringContainsString('"algorithm":"PBKDF2\/SHA-256"', $content);
        self::assertStringContainsString('"cost":' . CaptchaVerifier::CHALLENGE_COST, $content);
    }
}
