<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\InvalidCredential;

/**
 * Refusal of a protected link read with a wrong password.
 */
final class InvalidPassword extends InvalidCredential
{
    public function __construct()
    {
        parent::__construct('password.invalid', translationDomain: 'link');
    }
}
