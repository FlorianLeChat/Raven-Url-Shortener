<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `PATCH /v1/report/{id}`: the decision of the administrator, checked by ReviewReportService
 *  as for the console.
 */
final readonly class ReviewReportRequest
{
    public function __construct(
        public string $status = '',
        public bool $trusted = false
    ) {
    }
}
