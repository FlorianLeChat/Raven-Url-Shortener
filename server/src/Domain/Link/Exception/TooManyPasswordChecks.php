<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a password sent once the client has used its verifications of the minute, whether they were right or wrong.
 *
 * @author Claude
 */
final class TooManyPasswordChecks extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the next verification, 1 at least.
     *
     * @author Claude
     */
    public function __construct(int $retryAfter)
    {
        parent::__construct($retryAfter, 'password.too_many_checks', translationDomain: 'link');
    }
}
