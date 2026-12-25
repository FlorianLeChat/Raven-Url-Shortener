<?php

declare(strict_types=1);

namespace App\Action\Request;

use App\Domain\Link\Entity\Link;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of `POST /v1/slug/release`: the slug the links may take again.
 *
 * @author Claude
 */
final readonly class ReleaseSlugRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 50)]
        #[Assert\Regex(pattern: Link::SLUG_PATTERN)]
        public string $slug = ''
    ) {
    }
}
