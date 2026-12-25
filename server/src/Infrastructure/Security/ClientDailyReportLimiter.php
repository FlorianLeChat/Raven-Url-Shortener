<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Domain\Report\Port\DailyReportLimiter;
use App\Domain\Report\Exception\TooManyReports;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Gives each client the reports of a day the administrator set (see ReportSettings), whether the API limits are on or
 *  not. Visitors behind one address share them, and so does a whole IPv6 /48 block (see ClientKey::blockFromRequest()).
 * An access key granting `rate_limit_bypass` is not counted, as for the API limits. The limit fails open like them (see
 *  LimiterListener).
 *
 * @author Claude
 */
final readonly class ClientDailyReportLimiter implements DailyReportLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        private RateLimiterFactoryInterface $dailyReportLimiter
    ) {
    }

    /**
     * Takes reports from the client of the request, none to only read what is left.
     *
     * @return RateLimit|null The limit of the client, null when the access key of the request skips it.
     *
     * @author Claude
     */
    private function take(int $reports): ?RateLimit
    {
        $request = $this->requestStack->getMainRequest() ?? new Request();

        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass)) {
            return null;
        }

        return $this->dailyReportLimiter->create(ClientKey::blockFromRequest($request))->consume($reports);
    }

    /**
     * Builds the refusal of the limit.
     *
     * @author Claude
     */
    private static function refuse(RateLimit $limit): TooManyReports
    {
        return new TooManyReports(max(1, $limit->getRetryAfter()->getTimestamp() - time()), $limit->getLimit());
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
