<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Message;
use App\Domain\Shared\Violation;
use App\Domain\Shared\ValidationFailed;

/**
 * Refusal of a slug holding a word the administrator reserved.
 *
 * @author Claude
 */
final class SlugReserved extends ValidationFailed
{
    public function __construct(string $slug, string $word)
    {
        $message = new Message('reserved', ['%word%' => $word], 'slug');

        parent::__construct(['slug' => [new Violation('RESERVED_SLUG_ERROR', $slug, $message)]]);
    }
}
