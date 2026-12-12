<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `POST /v1/reminder-email/confirm`: the token of the confirmation email.
 *
 * @author Claude
 */
final readonly class ConfirmReminderRequest
{
    public function __construct(
        public string $token = ''
    ) {
    }
}
