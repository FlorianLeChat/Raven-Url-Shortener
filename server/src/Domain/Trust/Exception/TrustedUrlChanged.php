<?php

declare(strict_types=1);

namespace App\Domain\Trust\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal to accept a trust request once the link leads to another address than the one it was made for.
 *
 * @author Claude
 */
final class TrustedUrlChanged extends Conflict
{
    public function __construct()
    {
        parent::__construct('url_changed', translationDomain: 'trust');
    }
}
