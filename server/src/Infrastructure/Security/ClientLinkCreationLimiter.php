<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Exception\TooManyLinks;
use Symfony\Component\RateLimiter\RateLimit;
use App\Domain\Link\Port\LinkCreationLimiter;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Gives each client (see ClientKey) the links a day set by the administrator (see LinkQuotaSettings), whether the API
 *  limits are on or not, and more of them to an IPv6 /48 block, which a single subscriber may hold whole.
 * An access key granting `rate_limit_bypass` is not counted, as for the API limits. The limit fails open like them (see
 *  LimiterListener).
 *
 * @author Claude
 */
final readonly class ClientLinkCreationLimiter implements LinkCreationLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        private RateLimiterFactoryInterface $linkCreationLimiter,
        private RateLimiterFactoryInterface $linkBlockLimiter
    ) {
    }

    /**
     * Takes links from the client of the request, then from its block, none to only read what is left. A client past its
     *  own limit takes nothing from its block, so it cannot use up the share of its neighbours. What is left goes below
     *  zero once the administrator lowers a limit the client is already past.
     *
     * @return RateLimit|null The limit with the fewest links left, null when the access key of the request skips them.
     *
     * @author Claude
     */
    private function take(int $links): ?RateLimit
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass)) {
            return null;
        }

        $client = ClientKey::fromRequest($request);
        $block = ClientKey::blockFromRequest($request);
        $limit = $this->linkCreationLimiter->create($client)->consume($links);

        if ($block === $client || !$limit->isAccepted()) {
            return $limit;
        }

        $blockLimit = $this->linkBlockLimiter->create($block)->consume($links);
        $isBlockStricter = !$blockLimit->isAccepted()
            || $blockLimit->getRemainingTokens() < $limit->getRemainingTokens();

        return $isBlockStricter ? $blockLimit : $limit;
    }

    /**
     * Builds the refusal of the limit.
     *
     * @author Claude
     */
    private static function refuse(RateLimit $limit): TooManyLinks
    {
        return new TooManyLinks(max(1, $limit->getRetryAfter()->getTimestamp() - time()), $limit->getLimit());
    }

    public function check(): void
    {
        $limit = $this->take(0);

        if ($limit !== null && $limit->getRemainingTokens() <= 0) {
            throw self::refuse($limit);
        }
    }

    public function consume(): void
    {
        $limit = $this->take(1);

        if ($limit?->isAccepted() === false) {
            throw self::refuse($limit);
        }
    }
}
