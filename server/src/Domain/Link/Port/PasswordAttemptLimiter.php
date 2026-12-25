<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Exception\TooManyPasswordChecks;
use App\Domain\Link\Exception\TooManyPasswordAttempts;

/**
 * Limits the passwords sent to the protected links: the wrong ones by client of a link and by link, and all of them by
 *  client.
 */
interface PasswordAttemptLimiter
{
    /**
     * Refuses the attempt when the client or the link has no attempt left, before the password is checked, and counts
     *  the verification otherwise.
     * @throws TooManyPasswordAttempts When too many passwords were wrong, with the seconds until the next attempt.
     * @throws TooManyPasswordChecks When the client sent too many passwords, right or wrong.
     */
    public function check(Link $link): void;

    /**
     * Counts a wrong password against the client of the request and the link.
     */
    public function recordFailure(Link $link): void;
}
