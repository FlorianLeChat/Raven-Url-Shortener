<?php

declare(strict_types=1);

namespace App\Tests\Action\Captcha;

use App\Tests\TestHelperTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `GET /v1/captcha`, removed with ALTCHA v1.
 *
 * @author Claude
 */
final class V1GetCaptchaChallengeActionTest extends WebTestCase
{
    use TestHelperTrait;

    public function testRemovedEndpoint(): void
    {
        $client = self::createClient();

        self::loadFixtures($client->getKernel()->getProjectDir());

        $client->request('GET', '/v1/captcha');

        $response = $client->getResponse();

        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
        self::assertResponseHeaderSame('Deprecation', '@1775520000');
        self::assertResponseHeaderSame('Sunset', 'Wed, 07 Oct 2026 00:00:00 GMT');
        self::assertResponseHeaderSame(
            'Link',
            '<../v2/captcha>; rel="successor-version", <../docs>; rel="deprecation"; type="text/html"'
        );
        self::assertErrorBody(
            '{"code":410,"message":"This endpoint relied on ALTCHA v1 and no longer exists. Use \"GET /v2/captcha\"."}',
            (string) $response->getContent()
        );
    }
}
