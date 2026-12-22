<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `POST /v1/link/{identifier}/api-key/attach`: the management key the link moves to.
 *
 * @author Claude
 */
final readonly class AttachLinkRequest
{
    public function __construct(
        public string $apiKey = ''
    ) {
    }
}
