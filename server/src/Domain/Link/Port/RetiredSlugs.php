<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

/**
 * Slugs the links gave up (see RetiredSlug), which the administrator can make available again.
 *
 * @author Claude
 */
interface RetiredSlugs
{
    /**
     * Lets the links take the slug again.
     *
     * @return bool Whether the slug was retired.
     *
     * @author Claude
     */
    public function release(string $slug): bool;
}
