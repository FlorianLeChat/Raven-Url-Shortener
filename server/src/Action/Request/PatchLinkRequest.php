<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `PATCH /v1/link/{identifier}`: the single `field` to change, and its new `value`.
 */
final readonly class PatchLinkRequest
{
    public function __construct(
        public string $field = '',
        public string $value = ''
    ) {
    }
}
