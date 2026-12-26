<?php

declare(strict_types=1);

namespace App\Domain\Link\Enum;

/**
 * Order of the links the search of the administrators answers (see SearchLinksService). `visits` puts the most visited
 *  first, by the visits the statistics keep.
 *
 * @author Claude
 */
enum LinkSort: string
{
    case Newest = 'newest';
    case Oldest = 'oldest';
    case Visits = 'visits';
}
