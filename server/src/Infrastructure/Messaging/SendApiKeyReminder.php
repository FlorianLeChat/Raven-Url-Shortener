<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Email reminding the owner of a link that its API key expires soon (see ReminderEmailMailer::sendReminder()).
 *  The message names the key and the expiration date it warns about, so a key rotated meanwhile is not reminded.
 *
 * @author Claude
 */
final readonly class SendApiKeyReminder
{
    public function __construct(public Uuid $apiKeyId, public DateTimeImmutable $expiresAt)
    {
    }
}
