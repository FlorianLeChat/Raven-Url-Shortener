<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a change or a revocation of the access key the request itself sends, so an administrator never locks
 *  themselves out: another administrator key changes it.
 *
 * @author Claude
 */
final class AccessKeyInUse extends Conflict
{
    public function __construct()
    {
        parent::__construct('in_use', translationDomain: 'access_key');
    }
}
