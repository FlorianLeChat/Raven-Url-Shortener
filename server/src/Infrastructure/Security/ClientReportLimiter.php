<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Port\ReportLimiter;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Domain\Report\Exception\LinkAlreadyReported;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Gives each client one report of a link every 30 days, or the delay the administrator set (see ReportSettings),
 *  whether the API limits are on or not. Visitors behind one address share it, and so does a whole IPv6 /48 block (see
 *  ClientKey::blockFromRequest()): a subscriber holding one could otherwise lock a link alone.
 * An access key granting `rate_limit_bypass` is not counted, as for the API limits. The limit fails open like them (see
 *  LimiterListener).
 *
 * @author Claude
 */
final readonly class ClientReportLimiter implements ReportLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        private RateLimiterFactoryInterface $linkReportLimiter,
        private InstanceSettingsRepository $settings
    ) {
    }

    public function consume(Link $link): void
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass)) {
            return;
        }

        $limit = $this->linkReportLimiter->create($link->id . '|' . ClientKey::blockFromRequest($request))->consume();

        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());

            throw new LinkAlreadyReported($retryAfter, $this->settings->get()->links->reports->clientDays);
        }
    }
}
