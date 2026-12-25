<?php

declare(strict_types=1);

namespace App\Domain\Report\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Exception\LinkAlreadyReported;

/**
 * Limits each client to one report of a link, so a single visitor can neither use up the reports of the link nor
 *  close it again right after its review.
 *
 * @author Claude
 */
interface ReportLimiter
{
    /**
     * Counts a report of the link against the client of the request.
     * @throws LinkAlreadyReported When the client reported the link already.
     *
     * @author Claude
     */
    public function consume(Link $link): void;
}
