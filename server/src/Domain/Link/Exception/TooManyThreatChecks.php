<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a target URL sent once the client has used its checks of the day with the threat intelligence service.
 *
 * @author Claude
 */
final class TooManyThreatChecks extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the next check is allowed, 1 at least.
     *
     * @author Claude
     */
    public function __construct(int $retryAfter)
    {
        parent::__construct($retryAfter, 'too_many_threat_checks', translationDomain: 'link');
    }
}
