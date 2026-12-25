<?php

declare(strict_types=1);

namespace App\Domain\Report\Port;

use App\Domain\Report\Exception\TooManyReports;

/**
 * Limits the reports each client files a day over all the links, so a few clients cannot close many links nor bury the
 *  reports that matter.
 *
 * @author Claude
 */
interface DailyReportLimiter
{
    /**
     * Makes sure the client of the request has a report left, without counting one.
     * @throws TooManyReports When the client has none left, with the seconds until the next one.
     *
     * @author Claude
     */
    public function check(): void;

    /**
     * Counts a report against the client of the request, right before it is saved.
     * @throws TooManyReports When concurrent requests took the last one meanwhile.
     *
     * @author Claude
     */
    public function consume(): void;
}
