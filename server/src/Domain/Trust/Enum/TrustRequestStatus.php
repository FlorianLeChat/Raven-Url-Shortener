<?php

declare(strict_types=1);

namespace App\Domain\Trust\Enum;

/**
 * Review state of a trust request: an accepted request marks its link as trusted, a rejected one leaves it as it is.
 *
 * @author Claude
 */
enum TrustRequestStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
