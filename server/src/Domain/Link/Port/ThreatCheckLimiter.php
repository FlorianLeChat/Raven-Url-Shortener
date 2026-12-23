<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Exception\TooManyThreatChecks;

/**
 * Limits the checks of target URLs each client may use, since they share the quota the threat intelligence service
 *  gives the instance.
 *
 * @author Claude
 */
interface ThreatCheckLimiter
{
    /**
     * Counts a check against the client of the request.
     *
     * @throws TooManyThreatChecks When the client has none left, with the seconds until the next one.
     *
     * @author Claude
     */
    public function consume(): void;
}
