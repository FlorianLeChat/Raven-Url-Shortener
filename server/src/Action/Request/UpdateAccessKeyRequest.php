<?php

declare(strict_types=1);

namespace App\Action\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of `PATCH /v1/access-key/{id}`: each field left out keeps its value. The lists hold strings only; their
 *  values are checked by the constraints of the AccessKey entity, as for the console. An empty `expiresAt` makes the
 *  key never expire, and an empty `assistantTools` lifts its limit.
 *
 * @author Claude
 */
final readonly class UpdateAccessKeyRequest
{
    /**
     * @param list<string>|null $capabilities
     * @param list<string>|null $allowedOrigins
     * @param list<string>|null $assistantTools
     */
    public function __construct(
        #[Assert\Type('list'), Assert\All([new Assert\Type('string')])]
        public ?array $capabilities = null,
        #[Assert\Type('list'), Assert\All([new Assert\Type('string')])]
        public ?array $allowedOrigins = null,
        public ?string $expiresAt = null,
        #[Assert\Type('list'), Assert\All([new Assert\Type('string')])]
        public ?array $assistantTools = null,
        public ?string $name = null
    ) {
    }
}
