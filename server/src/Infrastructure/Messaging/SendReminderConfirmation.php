<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Symfony\Component\Uid\Uuid;

/**
 * Email asking to confirm the reminder address of the API keys sharing a token (see
 *  ReminderEmailMailer::sendConfirmation()), queued for the first of them, whose identifier names it in the logs.
 *  The message holds the clear token, which only the email discloses, but never the address, read again when it is
 *  sent: the queue is encrypted (see EncryptedMessageSerializer).
 *
 * @author Claude
 */
final readonly class SendReminderConfirmation
{
    public function __construct(public Uuid $apiKeyId, public string $token)
    {
    }
}
