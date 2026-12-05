<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Refusal of a request whose credential is malformed or wrong.
 */
abstract class InvalidCredential extends DomainException
{
}
