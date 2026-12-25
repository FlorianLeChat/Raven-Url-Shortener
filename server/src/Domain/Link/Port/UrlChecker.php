<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Exception\UnreachableUrl;

/**
 * Makes sure the target URL of a link answers before the link is saved, and tells where it leads.
 */
interface UrlChecker
{
    /**
     * @return string URL that answered: the one given, or the one it redirects to.
     * @throws UnreachableUrl When the URL is unreachable or does not answer with an accepted status.
     */
    public function check(string $url): string;
}
