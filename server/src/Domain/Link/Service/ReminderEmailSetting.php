<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Shared\Message;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\ReminderMailer;
use App\Domain\Link\Exception\LinkApiKeyMissing;

/**
 * Sets, changes or removes the address an owner is reminded at before the API key of their link expires.
 * A new address waits for its confirmation: a token is drawn, its hash kept on the key, and the clear value goes
 *  to the address only, so nobody can subscribe someone else. The confirmation answers to the token alone
 *  (see ConfirmReminderService).
 * A new address joins the confirmation of that address still waiting to be sent, if any: the key takes its token
 *  and no other email is queued (see ReminderMailer). An address that received its confirmation of the day is refused.
 *
 * @author Claude
 */
final readonly class ReminderEmailSetting
{
    /**
     * Random bytes of a confirmation token, written in hexadecimal so it travels in a URL as it is.
     */
    private const int TOKEN_BYTES = 32;

    public function __construct(private ReminderMailer $mailer)
    {
    }

    /**
     * Applies the address to the key of the link, in the language of the request. An address left out (null) or equal
     *  to the current one changes nothing, an empty one removes it, and any other replaces it until it is confirmed.
     *  The constraints of the address are checked with the link (see LinkCheck).
     * @return string|null The clear confirmation token of a new address, to queue once the link is saved
     *  (see queueConfirmation()), null otherwise, or when the address joins a queued confirmation.
     * @throws ValidationFailed When a new address is given while the API cannot send emails, or when a confirmation
     *  already went to it today.
     * @throws RandomException
     *
     * @author Claude
     */
    public function apply(Link $link, ?string $email, string $locale): ?string
    {
        $apiKey = $link->apiKey;
        $email = $email !== null ? trim($email) : null;

        if ($apiKey === null || $email === null || $email === $apiKey->reminderEmail) {
            return null;
        }

        $apiKey->clearReminder();

        if ($email === '') {
            return null;
        }

        if (!$this->mailer->isAvailable()) {
            $message = new Message('unavailable', domain: 'reminder');

            throw ValidationFailed::single('reminderEmail', 'REMINDER_UNAVAILABLE_ERROR', $email, $message);
        }

        $queuedToken = $this->mailer->findQueuedToken($email);

        if ($queuedToken === null && !$this->mailer->canConfirm($email)) {
            $message = new Message('confirmation_limited', domain: 'reminder');

            throw ValidationFailed::single('reminderEmail', 'REMINDER_LIMITED_ERROR', $email, $message);
        }

        $token = $queuedToken === null ? bin2hex(random_bytes(self::TOKEN_BYTES)) : null;

        $apiKey->reminderEmail = $email;
        $apiKey->isReminderChanged = true;
        $apiKey->reminderLocale = $locale;
        $apiKey->reminderToken = $token === null ? $queuedToken : SecretKey::hash($token);
        $apiKey->reminderRequestedAt = new DateTimeImmutable();

        return $token;
    }

    /**
     * Applies the address of a patch of the link (see apply()) and marks the link as updated.
     * @return string|null The clear confirmation token of a new address, null otherwise.
     * @throws LinkApiKeyMissing When an administrator sets a reminder address on a link without API key.
     * @throws ValidationFailed When a new address is given while the API cannot send emails.
     * @throws RandomException
     *
     * @author Claude
     */
    public function patch(Link $link, string $email, string $locale): ?string
    {
        if ($link->apiKey === null) {
            throw new LinkApiKeyMissing();
        }

        $link->updatedAt = new DateTimeImmutable();

        return $this->apply($link, $email, $locale);
    }

    /**
     * Queues the confirmation email of the address the link was just saved with, when apply() drew a token.
     *
     * @author Claude
     */
    public function queueConfirmation(Link $link, ?string $token): void
    {
        if ($token !== null && $link->apiKey !== null) {
            $this->mailer->queueConfirmation($link->apiKey, $token);
        }
    }
}
