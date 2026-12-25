<?php

declare(strict_types=1);

namespace App\Domain\Trust\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a trust request sent too soon after the previous request of the link.
 *
 * @author Claude
 */
final class TrustRequestTooSoon extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the link accepts a new request, 1 at least.
     * @param int $days Days a link waits between two requests.
     *
     * @author Claude
     */
    public function __construct(int $retryAfter, int $days)
    {
        parent::__construct($retryAfter, 'too_soon', ['%days%' => $days], 'trust');
    }
}
