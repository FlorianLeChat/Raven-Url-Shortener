<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Entity\Link;
use App\Domain\Factory\LinkFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Checks the password sent to a protected link, within two limits of wrong passwords, whatever
 *  `RATE_LIMIT_ENABLED` says (see `config/packages/rate_limiter.php`): 10 per 15 minutes for a client
 *  of a link (see ClientKey), so one client cannot lock the link for its other visitors, and 100 per 15 minutes
 *  for the link, so clients spread over many addresses cannot guess at will.
 *  The limits are read before the hash, so a guess past them costs no bcrypt computation.
 *  Their state lives in the database in production, not in Valkey: unlike the API limits (see LimiterListener),
 *  they keep counting during a Valkey outage.
 */
final readonly class LinkPasswordGuard
{
    public function __construct(
        private RateLimiterFactoryInterface $clientLimiter,
        private RateLimiterFactoryInterface $linkLimiter,
        private TranslatorInterface $translator
    ) {
    }

    /**
     * Refuses the attempt when the limiter has no attempt left.
     * @throws TooManyRequestsHttpException With the `Retry-After` header.
     */
    private function checkAttempts(LimiterInterface $limiter): void
    {
        $attempts = $limiter->consume(0);

        if ($attempts->getRemainingTokens() === 0) {
            $retryAfter = max(1, $attempts->getRetryAfter()->getTimestamp() - time());
            $message = $this->translator->trans('password.too_many_attempts', domain: 'link');

            throw new TooManyRequestsHttpException($retryAfter, $message);
        }
    }

    /**
     * Compares the plain password with the hash of the link, and counts it against the client and the link
     *  when it is wrong.
     * @throws TooManyRequestsHttpException When the client or the link has no attempt left, with the `Retry-After`
     *  header, even for the right password.
     * @throws AccessDeniedHttpException When the password does not match.
     */
    public function verify(Request $request, Link $link, string $password): void
    {
        $limiters = [
            $this->clientLimiter->create($link->id . '|' . ClientKey::fromRequest($request)),
            $this->linkLimiter->create((string) $link->id)
        ];

        foreach ($limiters as $limiter) {
            $this->checkAttempts($limiter);
        }

        if (!LinkFactory::verifyPassword((string) $link->password, $password)) {
            foreach ($limiters as $limiter) {
                $limiter->consume();
            }

            throw new AccessDeniedHttpException($this->translator->trans('password.invalid', domain: 'link'));
        }
    }
}
