<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a patch naming a field that cannot be changed this way. Its message is empty.
 */
final class UnknownPatchField extends DomainException
{
    public function __construct()
    {
        parent::__construct('');
    }
}
