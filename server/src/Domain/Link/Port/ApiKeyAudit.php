<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

/**
 * Records whether the API key a caller presented for a link was accepted, for the logs of the request.
 */
interface ApiKeyAudit
{
    /**
     * Records the outcome of the API key of the link.
     */
    public function record(bool $isAccepted): void;
}
