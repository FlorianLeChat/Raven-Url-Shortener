<?php

declare(strict_types=1);

namespace App\Domain\Trust\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a change of a link while its trust request waits for the administrator, who would otherwise vouch for an
 *  address they never read.
 *
 * @author Claude
 */
final class LinkAwaitingTrust extends Conflict
{
    public function __construct()
    {
        parent::__construct('link_locked', translationDomain: 'trust');
    }
}
