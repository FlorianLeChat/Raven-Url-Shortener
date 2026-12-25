<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\LinkApiKey;

/**
 * Emails the owner of a link who left an address to be reminded before their API key expires.
 * The confirmations of one address are grouped: the keys set to it while its confirmation waits to be sent share
 *  its token, and one email lists their links, so shortening ten links sends one email, not ten.
 *
 * @author Claude
 */
interface ReminderMailer
{
    /**
     * Tells whether reminder emails can be sent: the API sends emails, and a website exists to confirm the address on.
     *
     * @author Claude
     */
    public function isAvailable(): bool;

    /**
     * Finds the confirmation of this address still waiting to be sent, which a key set to it joins.
     * @return string|null The hash of its token, null when no confirmation of the address waits.
     *
     * @author Claude
     */
    public function findQueuedToken(string $email): ?string;

    /**
     * Tells whether a confirmation can go to the address: it receives one a day, whatever the links and the keys that
     *  name it, so nobody can flood someone else.
     *
     * @author Claude
     */
    public function canConfirm(string $email): bool;

    /**
     * Queues the email asking to confirm the reminder address of the key, sent once the keys set to the same
     *  address meanwhile could join it (see findQueuedToken()).
     * @param string $token Clear confirmation token, whose hash the key holds.
     *
     * @author Claude
     */
    public function queueConfirmation(LinkApiKey $apiKey, string $token): void;
}
