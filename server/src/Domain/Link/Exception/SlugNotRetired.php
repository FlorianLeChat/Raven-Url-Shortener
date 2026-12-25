<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal to release a slug no link gave up: it is free already, or a link uses it.
 *
 * @author Claude
 */
final class SlugNotRetired extends Conflict
{
    public function __construct()
    {
        parent::__construct('not_retired', translationDomain: 'slug');
    }
}
