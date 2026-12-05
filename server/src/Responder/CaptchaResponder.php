<?php

declare(strict_types=1);

namespace App\Responder;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the response of the CAPTCHA challenge endpoint.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class CaptchaResponder
{
    /**
     * Answers the challenge, never stored by a cache: each one can be solved only once.
     *
     * @param array<string, int|string> $challenge
     */
    public function challenge(array $challenge): JsonResponse
    {
        return new JsonResponse($challenge, headers: [
            'Cache-Control' => 'no-store'
        ]);
    }
}
