<?php

declare(strict_types=1);

namespace App\Action\Captcha;

use Random\RandomException;
use App\Responder\CaptchaResponder;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Infrastructure\Security\CaptchaDifficulty;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint giving the browser an ALTCHA v2 challenge to solve before a write request, when the CAPTCHA is enabled.
 */
#[Route(
    '/v{version}/captcha',
    requirements: ['version' => '2'],
    methods: ['GET'],
    stateless: true
)]
final class V2GetCaptchaChallengeAction extends AbstractController
{
    public function __construct(
        private readonly CaptchaVerifier $captcha,
        private readonly CaptchaDifficulty $difficulty,
        private readonly CaptchaResponder $responder
    ) {
    }

    /**
     * Answers a new challenge, never stored by a cache: each one can be solved only once.
     * @throws RandomException
     */
    public function __invoke(): JsonResponse
    {
        if (!$this->captcha->isRequired()) {
            throw new NotFoundHttpException();
        }

        return $this->responder->challenge($this->captcha->createChallenge($this->difficulty->get()));
    }
}
