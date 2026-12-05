<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Exception\TooManyPasswordAttempts;

/**
 * Limits the wrong passwords sent to a protected link, by client of the link and by link.
 */
interface PasswordAttemptLimiter
{
    /**
     * Refuses the attempt when the client or the link has no attempt left, before the password is checked.
     * @throws TooManyPasswordAttempts With the seconds until the next attempt.
     */
    public function check(Link $link): void;

    /**
     * Counts a wrong password against the client of the request and the link.
     */
    public function recordFailure(Link $link): void;
}
