<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a link an administrator decided on, or has yet to: nobody can read or manage it then.
 */
abstract class LinkLocked extends DomainException
{
}
