<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\Link\Port\OutboundCheckLimiter;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Domain\Link\Exception\TooManyOutboundChecks;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Gives each client, then each IPv6 /48 block, the checks a day set by the administrator (see LinkQuotaSettings), the
 *  target URLs counted apart from the webhooks, the MQTT brokers and the domains of the email addresses, whether the
 *  API limits are on or not. It counts the same clients as ClientLinkCreationLimiter. The defaults give them three
 *  checks for each link of a full batch of the website: a webhook, a broker and a mistake, or a target URL and two
 *  mistakes.
 * An access key granting `rate_limit_bypass` is not counted, as for the API limits. The limits fail open like them (see
 *  LimiterListener).
 *
 * @author Claude
 */
final readonly class ClientOutboundCheckLimiter implements OutboundCheckLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        private RateLimiterFactoryInterface $urlLimiter,
        private RateLimiterFactoryInterface $urlBlockLimiter,
        private RateLimiterFactoryInterface $destinationLimiter,
        private RateLimiterFactoryInterface $destinationBlocks
    ) {
    }

    /**
     * Counts a check against the client of the request, then against its block. A client past its own limit takes
     *  nothing from its block, so it cannot use up the share of its neighbours.
     *
     * @return int|null Seconds until the next check when the client has none left, null when the check may leave.
     *
     * @author Claude
     */
    private function take(RateLimiterFactoryInterface $clients, RateLimiterFactoryInterface $blocks): ?int
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass)) {
            return null;
        }

        $client = ClientKey::fromRequest($request);
        $block = ClientKey::blockFromRequest($request);
        $limit = $clients->create($client)->consume();

        if ($block !== $client && $limit->isAccepted()) {
            $limit = $blocks->create($block)->consume();
        }

        return $limit->isAccepted() ? null : max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }

    public function consumeUrl(): void
    {
        $retryAfter = $this->take($this->urlLimiter, $this->urlBlockLimiter);

        if ($retryAfter !== null) {
            throw TooManyOutboundChecks::ofUrls($retryAfter);
        }
    }

    public function consumeDestination(): void
    {
        $retryAfter = $this->take($this->destinationLimiter, $this->destinationBlocks);

        if ($retryAfter !== null) {
            throw TooManyOutboundChecks::ofDestinations($retryAfter);
        }
    }

    public function consumeEmailDomain(): void
    {
        $request = $this->requestStack->getMainRequest();

        if ($request === null || $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN)) {
            return;
        }

        $retryAfter = $this->take($this->destinationLimiter, $this->destinationBlocks);

        if ($retryAfter !== null) {
            throw TooManyOutboundChecks::ofEmails($retryAfter);
        }
    }
}
