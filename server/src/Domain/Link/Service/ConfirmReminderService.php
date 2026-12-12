<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Port\ReminderTokenFinder;
use App\Domain\Link\Exception\InvalidReminderToken;

/**
 * Confirms the reminder address of the API keys sharing the token emailed to it: only the owner of the address
 *  holds it, so the reminders reach no one who did not ask for them.
 *
 * @author Claude
 */
final readonly class ConfirmReminderService
{
    /**
     * Shape of a token drawn by ReminderEmailSetting: 32 bytes in hexadecimal.
     */
    private const string TOKEN_PATTERN = '/^[0-9a-f]{64}$/D';

    public function __construct(private LinkRepository $repository, private ReminderTokenFinder $tokenFinder)
    {
    }

    /**
     * Marks the address of every key holding the token as confirmed, and forgets the token: it confirms once.
     *  A key set more than LinkApiKey::REMINDER_CONFIRMATION_DAYS ago stays unconfirmed, as the cleanup erases it.
     * @throws InvalidReminderToken When the token is malformed, unknown, used already or older than
     *  LinkApiKey::REMINDER_CONFIRMATION_DAYS.
     *
     * @author Claude
     */
    public function confirm(string $token): void
    {
        $isWellFormed = preg_match(self::TOKEN_PATTERN, $token) === 1;
        $apiKeys = $isWellFormed ? $this->tokenFinder->findApiKeysByReminderToken(SecretKey::hash($token)) : [];
        $requestedAfter = new DateTimeImmutable(sprintf('-%d days', LinkApiKey::REMINDER_CONFIRMATION_DAYS));
        $pendingKeys = array_filter($apiKeys, static fn (LinkApiKey $apiKey): bool
            => $apiKey->reminderRequestedAt > $requestedAfter);

        if ($pendingKeys === []) {
            throw new InvalidReminderToken();
        }

        foreach ($pendingKeys as $apiKey) {
            $apiKey->reminderToken = null;
            $apiKey->reminderConfirmedAt = new DateTimeImmutable();

            $this->repository->save($apiKey->link);
        }
    }
}
