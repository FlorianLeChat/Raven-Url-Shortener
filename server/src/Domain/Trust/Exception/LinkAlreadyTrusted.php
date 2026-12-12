<?php

declare(strict_types=1);

namespace App\Domain\Trust\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a trust request for a link that is already trusted.
 *
 * @author Claude
 */
final class LinkAlreadyTrusted extends Conflict
{
    public function __construct()
    {
        parent::__construct('already_trusted', translationDomain: 'trust');
    }
}
