<?php

declare(strict_types=1);

namespace App\Tests\Action\Captcha;

use App\Responder\CaptchaResponder;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\Store\InMemoryStore;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Action\Captcha\GetCaptchaChallengeAction;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tests of `GET /v1/captcha`.
 */
final class GetCaptchaChallengeActionTest extends WebTestCase
{
    public function testChallengeWithDisabledCaptcha(): void
    {
        $client = self::createClient();
        $client->request('GET', '/v1/captcha');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testChallengeWithEnabledCaptcha(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $verifier = new CaptchaVerifier(true, 'captcha-hmac-key', new LockFactory(new InMemoryStore()), $translator);
        $action = new GetCaptchaChallengeAction($verifier, new CaptchaResponder());

        $response = $action();
        $content = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertJson($content);
        self::assertStringContainsString('"algorithm":"SHA-256"', $content);
        self::assertStringContainsString('"maxnumber":100000', $content);
    }
}
