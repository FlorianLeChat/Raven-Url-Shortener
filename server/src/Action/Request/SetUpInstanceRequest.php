<?php

declare(strict_types=1);

namespace App\Action\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of `POST /v1/instance/setup`: the setup token printed by `app:setup-token` and the features chosen for the
 *  instance, each left out staying open. A value of the wrong type is refused by the denormalization of the body.
 *
 * @author Claude
 */
final readonly class SetUpInstanceRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $token = '',
        public ?bool $linkCreation = null,
        public ?bool $webhooks = null,
        public ?bool $mqtt = null
    ) {
    }
}
