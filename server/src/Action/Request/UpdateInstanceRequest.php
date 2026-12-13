<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * Body of `PATCH /v1/instance`: each feature left out keeps its current state. A value that is not a boolean
 *  is refused by the denormalization of the body.
 *
 * @author Claude
 */
final readonly class UpdateInstanceRequest
{
    public function __construct(
        public ?bool $linkCreation = null,
        public ?bool $webhooks = null,
        public ?bool $mqtt = null
    ) {
    }
}
