<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `POST /v1/link`. The constraints of the link are those of the Link entity, checked once it is built;
 *  a left out `slug` is drawn at random.
 */
final readonly class CreateLinkRequest
{
    public function __construct(
        public string $url = '',
        public ?string $slug = null,
        public LinkOptionsRequest $options = new LinkOptionsRequest()
    ) {
    }
}
