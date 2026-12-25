<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Link\Port\RetiredSlugs;
use App\Domain\Link\Exception\SlugNotRetired;

/**
 * Offers again a slug a link gave up, on behalf of the administrator.
 *
 * @author Claude
 */
final readonly class ReleaseSlugService
{
    public function __construct(private RetiredSlugs $retiredSlugs)
    {
    }

    /**
     * @throws SlugNotRetired When no link gave up the slug.
     *
     * @author Claude
     */
    public function release(string $slug): void
    {
        if (!$this->retiredSlugs->release($slug)) {
            throw new SlugNotRetired();
        }
    }
}
