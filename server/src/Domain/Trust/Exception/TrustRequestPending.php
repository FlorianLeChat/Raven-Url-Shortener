<?php

declare(strict_types=1);

namespace App\Domain\Trust\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a trust request while another request of the link still waits for the administrator.
 *
 * @author Claude
 */
final class TrustRequestPending extends Conflict
{
    public function __construct()
    {
        parent::__construct('pending', translationDomain: 'trust');
    }
}
