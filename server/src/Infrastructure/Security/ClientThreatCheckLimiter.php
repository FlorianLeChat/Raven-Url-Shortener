<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Port\ThreatCheckLimiter;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\Link\Exception\TooManyThreatChecks;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Gives each client (see ClientKey) the checks with Google Safe Browsing the administrator allows over 24 hours (see
 *  SafeBrowsingSettings), whether the API limits are on or not, so one client cannot use up the quota of the instance
 *  and close the creation of links to everyone. Clients spread over many addresses still can.
 * An access key granting `rate_limit_bypass` is not counted, as for the API limits. The limit fails open like them (see
 *  LimiterListener).
 *
 * @author Claude
 */
final readonly class ClientThreatCheckLimiter implements ThreatCheckLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        private RateLimiterFactoryInterface $threatCheckLimiter
    ) {
    }

    public function consume(): void
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass)) {
            return;
        }

        $limit = $this->threatCheckLimiter->create(ClientKey::fromRequest($request))->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyThreatChecks(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
    }
}
