<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a test of a webhook or an MQTT broker that has used its events of the minute.
 */
final class DestinationRateLimited extends RateLimited
{
    public function __construct(int $retryAfter)
    {
        parent::__construct($retryAfter, 'too_many_requests', translationDomain: 'http');
    }
}
