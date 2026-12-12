<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

use App\Domain\Link\Entity\Link;
use App\Domain\Trust\Entity\TrustRequest;

/**
 * Link read by its owner for its management, with its latest trust request, so the owner sees whether one waits.
 *
 * @author Claude
 */
final readonly class ManagedLink
{
    public function __construct(
        public Link $link,
        public ?TrustRequest $trustRequest
    ) {
    }
}
