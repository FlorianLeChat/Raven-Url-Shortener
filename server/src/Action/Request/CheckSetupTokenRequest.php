<?php

declare(strict_types=1);

namespace App\Action\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of `POST /v1/instance/setup-token`: the setup token printed by `app:setup-token`, with the constraints of
 *  SetUpInstanceRequest.
 *
 * @author Claude
 */
final readonly class CheckSetupTokenRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $token = ''
    ) {
    }
}
