<?php

declare(strict_types=1);

namespace App\Action\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of `POST /v1/access-key`. The lists hold strings only; their values are checked by the constraints
 *  of the AccessKey entity, as for the console.
 */
final readonly class CreateAccessKeyRequest
{
    /**
     * @param list<string> $capabilities
     * @param list<string> $allowedOrigins
     * @param list<string> $assistantTools
     */
    public function __construct(
        public string $name = '',
        #[Assert\Type('list'), Assert\All([new Assert\Type('string')])]
        public array $capabilities = [],
        #[Assert\Type('list'), Assert\All([new Assert\Type('string')])]
        public array $allowedOrigins = [],
        public string $expiresAt = '',
        #[Assert\Type('list'), Assert\All([new Assert\Type('string')])]
        public array $assistantTools = []
    ) {
    }
}
