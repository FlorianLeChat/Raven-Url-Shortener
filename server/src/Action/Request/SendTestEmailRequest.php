<?php

declare(strict_types=1);

namespace App\Action\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of `POST /v1/instance/test-email`: the address receiving the test email.
 *
 * @author Claude
 */
final readonly class SendTestEmailRequest
{
    public function __construct(
        #[Assert\Email]
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $email = ''
    ) {
    }
}
