<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `POST /v1/link/{identifier}/trust-request`: why the owner asks for their link to be trusted. The constraints
 *  are those of the TrustRequest entity.
 *
 * @author Claude
 */
final readonly class RequestTrustRequest
{
    public function __construct(
        public string $reason = ''
    ) {
    }
}
