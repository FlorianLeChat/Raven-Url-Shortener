<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a change to an expired key: a new date would make a value that leaked since then valid again.
 *
 * @author Claude
 */
final class AccessKeyExpired extends Conflict
{
    public function __construct()
    {
        parent::__construct('expired', translationDomain: 'access_key');
    }
}
