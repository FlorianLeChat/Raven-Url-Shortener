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
 * An AI assistant creating a link without the CAPTCHA (see CaptchaVerifier::IS_EXEMPT) is held to a lower number first,
 *  shared by its whole block (see McpSettings).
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
        private RateLimiterFactoryInterface $linkBlockLimiter,
        private RateLimiterFactoryInterface $assistantLinkLimiter
    ) {
    }

    /**
     * Takes links from each limit the request is held to, the narrowest first, none to only read what is left. A client
     *  past one takes nothing from the next, so it cannot use up the share of its neighbours. What is left goes below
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
        $isExempt = $this->requestStack->getCurrentRequest()?->attributes->getBoolean(CaptchaVerifier::IS_EXEMPT);
        $limiters = [
            ...($isExempt === true ? [$this->assistantLinkLimiter->create($block)] : []),
            $this->linkCreationLimiter->create($client),
            ...($block === $client ? [] : [$this->linkBlockLimiter->create($block)])
        ];
        $strictest = null;

        foreach ($limiters as $limiter) {
            $limit = $limiter->consume($links);

            if (!$limit->isAccepted()) {
                return $limit;
            }

            $isStricter = $strictest === null || $limit->getRemainingTokens() < $strictest->getRemainingTokens();
            $strictest = $isStricter ? $limit : $strictest;
        }

        return $strictest;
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

    public function record(): void
    {
        $this->take(1);
    }

    public function consume(): void
    {
        $limit = $this->take(1);

        if ($limit?->isAccepted() === false) {
            throw self::refuse($limit);
        }
    }
}
