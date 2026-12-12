<?php

declare(strict_types=1);

namespace App\Domain\Trust\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a review of a trust request an administrator has already closed.
 *
 * @author Claude
 */
final class TrustRequestAlreadyReviewed extends Conflict
{
    public function __construct()
    {
        parent::__construct('already_reviewed', translationDomain: 'trust');
    }
}
