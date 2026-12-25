<?php

declare(strict_types=1);

namespace App\Domain\Report\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a report from a client that has filed its reports of the day.
 *
 * @author Claude
 */
final class TooManyReports extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the next report is allowed, 1 at least.
     * @param int $maximum Reports a client can file a day.
     *
     * @author Claude
     */
    public function __construct(int $retryAfter, int $maximum)
    {
        parent::__construct($retryAfter, 'too_many_reports', ['%max%' => $maximum], 'report');
    }
}
