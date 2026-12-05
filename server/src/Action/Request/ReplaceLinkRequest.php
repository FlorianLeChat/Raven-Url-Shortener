<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `PUT /v1/link/{identifier}`: a left out `url`, `slug` or option keeps its current value.
 */
final readonly class ReplaceLinkRequest
{
    public function __construct(
        public ?string $url = null,
        public ?string $slug = null,
        public LinkOptionsRequest $options = new LinkOptionsRequest()
    ) {
    }
}
