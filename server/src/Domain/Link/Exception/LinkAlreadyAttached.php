<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a link attached to the management key it already has.
 *
 * @author Claude
 */
final class LinkAlreadyAttached extends Conflict
{
    public function __construct()
    {
        parent::__construct('already_attached', translationDomain: 'api_key');
    }
}
