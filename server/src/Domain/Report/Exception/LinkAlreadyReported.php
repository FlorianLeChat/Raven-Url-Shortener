<?php

declare(strict_types=1);

namespace App\Domain\Report\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a report from a client that already reported the link.
 *
 * @author Claude
 */
final class LinkAlreadyReported extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the client can report the link again, 1 at least.
     * @param int $days Days a client waits between two reports of the same link.
     *
     * @author Claude
     */
    public function __construct(int $retryAfter, int $days)
    {
        parent::__construct($retryAfter, 'already_reported', ['%count%' => $days], 'report');
    }
}
