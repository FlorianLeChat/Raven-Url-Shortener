<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a patch naming a field that cannot be changed this way. Its message lists the accepted fields
 *  without repeating the rejected one, so the response sends back no value of the client.
 */
final class UnknownPatchField extends DomainException
{
    public function __construct()
    {
        parent::__construct('unknown_field', translationDomain: 'link');
    }
}
