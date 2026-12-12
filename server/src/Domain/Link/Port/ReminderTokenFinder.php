<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\LinkApiKey;

/**
 * Finds the API keys waiting for the confirmation of their reminder address (see ConfirmReminderService).
 *
 * @author Claude
 */
interface ReminderTokenFinder
{
    /**
     * Finds the API keys whose reminder address waits for the confirmation token of this hash, with their link:
     *  the keys set to one address while its confirmation waited share its token.
     *
     * @return LinkApiKey[]
     *
     * @author Claude
     */
    public function findApiKeysByReminderToken(string $tokenHash): array;
}
