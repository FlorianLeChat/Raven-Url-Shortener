<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of the setup of an instance that already has its administrator, or of a setup token asked for it.
 *
 * @author Claude
 */
final class InstanceAlreadyInitialized extends Conflict
{
    public function __construct()
    {
        parent::__construct('already_initialized', translationDomain: 'instance');
    }
}
