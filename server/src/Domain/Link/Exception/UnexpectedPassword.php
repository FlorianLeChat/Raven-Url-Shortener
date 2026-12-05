<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a password sent to a link without one: on a private API, the password stands for the private API key,
 *  so ignoring it would give the link to a request holding neither.
 */
final class UnexpectedPassword extends DomainException
{
    public function __construct()
    {
        parent::__construct('password.unexpected', translationDomain: 'link');
    }
}
