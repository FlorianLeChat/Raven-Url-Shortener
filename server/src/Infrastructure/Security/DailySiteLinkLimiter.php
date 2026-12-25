<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Port\SiteLinkLimiter;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Link\Exception\TooManyLinksToSite;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Gives each site the new links a day set by the administrator, from all the clients and from each of them (see
 *  LinkQuotaSettings), whether the API limits are on or not. A whole IPv6 /48 block counts as one client (see
 *  ClientKey::blockFromRequest()). The limits fail open like those of the API (see LimiterListener).
 *
 * @author Claude
 */
final readonly class DailySiteLinkLimiter implements SiteLinkLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        private RateLimiterFactoryInterface $siteLinkLimiter,
        private RateLimiterFactoryInterface $clientSiteLimiter
    ) {
    }

    /**
     * Takes links to the site from the client of the request, none to only read what is left, which goes below zero
     *  once the administrator lowers a limit the client is already past.
     *
     * @author Claude
     */
    private function takeFromClient(string $site, int $links): RateLimit
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        return $this->clientSiteLimiter->create(ClientKey::blockFromRequest($request) . '|' . $site)->consume($links);
    }

    /**
     * Reads the seconds until the limit allows another link, 1 at least.
     *
     * @author Claude
     */
    private static function getRetryAfter(RateLimit $limit): int
    {
        return max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }

    public function check(string $site): void
    {
        $clientLimit = $this->takeFromClient($site, 0);

        if ($clientLimit->getRemainingTokens() <= 0) {
            throw TooManyLinksToSite::fromClient(self::getRetryAfter($clientLimit), $clientLimit->getLimit());
        }

        $siteLimit = $this->siteLinkLimiter->create($site)->consume(0);

        if ($siteLimit->getRemainingTokens() <= 0) {
            throw TooManyLinksToSite::fromEveryone(self::getRetryAfter($siteLimit), $siteLimit->getLimit());
        }
    }

    public function consume(string $site): void
    {
        $clientLimit = $this->takeFromClient($site, 1);

        if (!$clientLimit->isAccepted()) {
            throw TooManyLinksToSite::fromClient(self::getRetryAfter($clientLimit), $clientLimit->getLimit());
        }

        $siteLimit = $this->siteLinkLimiter->create($site)->consume();

        if (!$siteLimit->isAccepted()) {
            throw TooManyLinksToSite::fromEveryone(self::getRetryAfter($siteLimit), $siteLimit->getLimit());
        }
    }
}
