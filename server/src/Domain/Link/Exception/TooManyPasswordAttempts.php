<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a password sent once the client or the link has used its wrong passwords, even the right one.
 */
final class TooManyPasswordAttempts extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the next attempt is counted, 1 at least.
     */
    public function __construct(int $retryAfter)
    {
        parent::__construct($retryAfter, 'password.too_many_attempts', translationDomain: 'link');
    }
}
