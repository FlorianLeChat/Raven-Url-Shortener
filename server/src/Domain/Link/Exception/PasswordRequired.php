<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\CredentialRequired;

/**
 * Refusal of a protected link read without its password.
 */
final class PasswordRequired extends CredentialRequired
{
    public function __construct()
    {
        parent::__construct('Password', 'password.missing', 'link');
    }
}
