<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of one more link on a management key that manages as many as the administrator allows
 *  (see LinkSettings::$maxLinksPerKey).
 *
 * @author Claude
 */
final class ManagementKeyFull extends Conflict
{
    public function __construct(int $limit)
    {
        parent::__construct('full', ['%limit%' => $limit], 'api_key');
    }
}
