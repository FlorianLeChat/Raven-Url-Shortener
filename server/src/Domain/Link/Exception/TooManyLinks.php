<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a new link, or of a change of one, once the client has used its links of the day.
 *
 * @author Claude
 */
final class TooManyLinks extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the next link is allowed, 1 at least.
     * @param int $maximum Links a client can create a day.
     *
     * @author Claude
     */
    public function __construct(int $retryAfter, int $maximum)
    {
        parent::__construct($retryAfter, 'too_many_links', ['%max%' => $maximum], 'link');
    }
}
