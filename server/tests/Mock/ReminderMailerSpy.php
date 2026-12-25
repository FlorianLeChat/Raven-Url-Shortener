<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Port\ReminderMailer;

/**
 * Reminder mailer of the domain tests: available or not as told, with the token hash of a queued confirmation
 *  when given one, it keeps the confirmations it is asked to queue.
 *
 * @author Claude
 */
final class ReminderMailerSpy implements ReminderMailer
{
    /**
     * @var list<array{LinkApiKey, string}> Confirmations queued, with their token, in order.
     */
    public private(set) array $confirmations = [];

    public function __construct(
        private readonly bool $isAvailable = true,
        private readonly ?string $queuedToken = null,
        private readonly bool $canConfirm = true
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function findQueuedToken(string $email): ?string
    {
        return $this->queuedToken;
    }

    public function canConfirm(string $email): bool
    {
        return $this->canConfirm;
    }

    public function queueConfirmation(LinkApiKey $apiKey, string $token): void
    {
        $this->confirmations[] = [$apiKey, $token];
    }
}
