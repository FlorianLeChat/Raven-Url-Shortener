<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Message;
use App\Domain\Shared\Violation;
use App\Domain\Shared\ValidationFailed;

/**
 * Refusal of a slug another link already uses.
 */
final class SlugTaken extends ValidationFailed
{
    public function __construct(string $slug)
    {
        parent::__construct([
            'slug' => [new Violation('DUPLICATE_SLUG_ERROR', $slug, new Message('already_used', domain: 'slug'))]
        ]);
    }
}
