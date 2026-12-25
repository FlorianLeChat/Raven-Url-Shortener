<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\VisitLimiter;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Counts one visit of a link per client every 30 days, whether the API limits are on or not (see
 *  `config/packages/rate_limiter.php`). Visitors behind one address share it, and so does a whole IPv6 /48 block (see
 *  ClientKey::blockFromRequest()): a subscriber holding one could otherwise use up the visits alone.
 * An access key granting `rate_limit_bypass` counts at each visit: it may belong to a server that opens the links for
 *  its own visitors. While no store answers, every visit counts, as the limits fail open (see LimiterListener).
 *
 * @author Claude
 */
final readonly class ClientVisitLimiter implements VisitLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        private RateLimiterFactoryInterface $linkVisitLimiter
    ) {
    }

    public function recordVisit(Link $link): bool
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass)) {
            return true;
        }

        $key = $link->id . '|' . ClientKey::blockFromRequest($request);

        return $this->linkVisitLimiter->create($key)->consume()->isAccepted();
    }
}
