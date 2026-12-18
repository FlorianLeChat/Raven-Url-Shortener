<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Entity\Link;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Link\Port\PasswordAttemptLimiter;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\LimiterInterface;
use App\Domain\Link\Exception\TooManyPasswordAttempts;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limits the wrong passwords sent to a protected link with two limits, whether the API limits are on or not
 *  (see `config/packages/rate_limiter.php`): 10 per 15 minutes for a client
 *  of a link (see ClientKey), so one client cannot lock the link for its other visitors, and 100 per 15 minutes
 *  for the link, so clients spread over many addresses cannot guess at will.
 *  The limits are read before the hash is checked, so a guess past them costs no bcrypt computation.
 *  Their state lives in the database in production, not in Valkey: unlike the API limits (see LimiterListener),
 *  they keep counting during a Valkey outage.
 * Outside a request, the client is the local host.
 */
final readonly class LinkPasswordGuard implements PasswordAttemptLimiter
{
    public function __construct(
        private RateLimiterFactoryInterface $clientLimiter,
        private RateLimiterFactoryInterface $linkLimiter,
        private RequestStack $requestStack
    ) {
    }

    /**
     * Limiters of the client of the request being handled for the link, and of the link.
     *
     * @return list<LimiterInterface>
     */
    private function getLimiters(Link $link): array
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        return [
            $this->clientLimiter->create($link->id . '|' . ClientKey::fromRequest($request)),
            $this->linkLimiter->create((string) $link->id)
        ];
    }

    public function check(Link $link): void
    {
        foreach ($this->getLimiters($link) as $limiter) {
            $attempts = $limiter->consume(0);

            if ($attempts->getRemainingTokens() === 0) {
                throw new TooManyPasswordAttempts(max(1, $attempts->getRetryAfter()->getTimestamp() - time()));
            }
        }
    }

    public function recordFailure(Link $link): void
    {
        foreach ($this->getLimiters($link) as $limiter) {
            $limiter->consume();
        }
    }
}
