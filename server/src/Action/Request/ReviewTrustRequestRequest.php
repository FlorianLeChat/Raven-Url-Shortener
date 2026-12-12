<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `PATCH /v1/trust-request/{id}`: the decision of the administrator, checked by ReviewTrustRequestService
 *  as for the console.
 *
 * @author Claude
 */
final readonly class ReviewTrustRequestRequest
{
    public function __construct(
        public string $status = ''
    ) {
    }
}
