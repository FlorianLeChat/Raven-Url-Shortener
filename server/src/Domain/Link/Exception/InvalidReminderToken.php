<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a reminder confirmation whose token is unknown, already used or older than its confirmation delay.
 *
 * @author Claude
 */
final class InvalidReminderToken extends DomainException
{
    public function __construct()
    {
        parent::__construct('invalid_token', translationDomain: 'reminder');
    }
}
