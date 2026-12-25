<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Exception\TooManyLinksToSite;

/**
 * Limits the new links to one site a day: from all clients together, which changing address does not get around, and
 *  from each client, so one alone cannot use up the links of a site.
 *
 * @author Claude
 */
interface SiteLinkLimiter
{
    /**
     * Makes sure the site (see TargetSite) can receive one more link, without counting it.
     * @throws TooManyLinksToSite When the site has received its links of the day, from the client or from all of them, with the seconds until the next one.
     *
     * @author Claude
     */
    public function check(string $site): void;

    /**
     * Counts a link to the site (see TargetSite).
     * @throws TooManyLinksToSite When concurrent requests took the last one meanwhile.
     *
     * @author Claude
     */
    public function consume(string $site): void;
}
