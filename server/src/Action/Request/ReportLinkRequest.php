<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `POST /v1/link/{identifier}/report`. The constraints are those of the Report entity;
 *  an empty `email` files the report without one.
 */
final readonly class ReportLinkRequest
{
    public function __construct(
        public string $reason = '',
        public string $email = ''
    ) {
    }
}
