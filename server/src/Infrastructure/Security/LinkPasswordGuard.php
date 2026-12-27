<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Entity\Link;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\Link\Port\PasswordAttemptLimiter;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\LimiterInterface;
use App\Domain\Link\Exception\TooManyPasswordChecks;
use App\Domain\Link\Exception\TooManyPasswordAttempts;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limits the passwords sent to the protected links with the three limits of the administrator (see RateLimitSettings),
 *  whether the API limits are on or not. The wrong ones of a client on a link in 15 minutes (see ClientKey): one client
 *  cannot lock the link for its other visitors. The wrong ones of the link in 15 minutes: clients spread over many
 *  addresses cannot guess at will. Those of a client in a minute, right or wrong and over every link: one client cannot
 *  keep the processor busy with bcrypt. An access key granting `rate_limit_bypass` is not held to this last one, as for
 *  the API limits.
 *  The limits are read before the hash is checked, so a password past them costs no bcrypt computation.
 *  Their state lives in the database alone in production (see `config/packages/cache.php`).
 * Outside a request, the client is the local host.
 */
final readonly class LinkPasswordGuard implements PasswordAttemptLimiter
{
    public function __construct(
        private RateLimiterFactoryInterface $checkLimiter,
        private RateLimiterFactoryInterface $clientLimiter,
        private RateLimiterFactoryInterface $linkLimiter,
        private RequestStack $requestStack
    ) {
    }

    /**
     * Counts a verification for the client of the request, unless its access key skips the limits.
     * @throws TooManyPasswordChecks When the client has used its verifications of the minute.
     *
     * @author Claude
     */
    private function consumeCheck(): void
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass)) {
            return;
        }

        $checks = $this->checkLimiter->create(ClientKey::fromRequest($request))->consume();

        if (!$checks->isAccepted()) {
            throw new TooManyPasswordChecks(max(1, $checks->getRetryAfter()->getTimestamp() - time()));
        }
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

    /**
     * Refuses the attempt once a limit is reached. Less than zero attempts are left when the administrator lowered the
     *  limit under the ones already counted.
     *
     * @author Claude
     */
    public function check(Link $link): void
    {
        foreach ($this->getLimiters($link) as $limiter) {
            $attempts = $limiter->consume(0);

            if ($attempts->getRemainingTokens() <= 0) {
                throw new TooManyPasswordAttempts(max(1, $attempts->getRetryAfter()->getTimestamp() - time()));
            }
        }

        $this->consumeCheck();
    }

    public function recordFailure(Link $link): void
    {
        foreach ($this->getLimiters($link) as $limiter) {
            $limiter->consume();
        }
    }
}
