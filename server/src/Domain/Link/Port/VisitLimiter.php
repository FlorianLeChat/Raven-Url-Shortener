<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\Link;

/**
 * Remembers the clients that opened a link holding a visit limit, so a single visitor opening it again and again cannot
 *  use up the visits of the others.
 *
 * @author Claude
 */
interface VisitLimiter
{
    /**
     * Records the client of the request on the link, and tells whether its visit counts: the first one does.
     *
     * @author Claude
     */
    public function recordVisit(Link $link): bool;
}
