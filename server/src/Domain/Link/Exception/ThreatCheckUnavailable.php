<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DependencyFailed;

/**
 * Refusal of a target URL while the threat intelligence service cannot check it.
 *
 * @author Claude
 */
final class ThreatCheckUnavailable extends DependencyFailed
{
    /**
     * @param bool $isOutage Whether the service is down or out of quota, false when it refused the request itself.
     *
     * @author Claude
     */
    public function __construct(public readonly bool $isOutage = true)
    {
        parent::__construct('threat_check_unavailable', translationDomain: 'link');
    }
}
