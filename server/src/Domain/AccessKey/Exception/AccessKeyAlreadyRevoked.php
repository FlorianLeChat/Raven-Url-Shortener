<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of the revocation of a key already revoked.
 */
final class AccessKeyAlreadyRevoked extends Conflict
{
    public function __construct()
    {
        parent::__construct('already_revoked', translationDomain: 'access_key');
    }
}
