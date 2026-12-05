<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `POST /v1/slug`: the slug whose availability the dashboard checks.
 */
final readonly class CheckSlugRequest
{
    public function __construct(
        public string $slug = ''
    ) {
    }
}
