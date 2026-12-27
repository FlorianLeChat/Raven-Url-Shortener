<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\TargetSite;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\SiteLinkLimiter;
use App\Domain\Link\Exception\TooManyLinksToSite;

/**
 * Caps the new links to one site, whoever creates them: a phishing campaign spread over many addresses still leads to
 *  the same site.
 *
 * @author Claude
 */
final readonly class SiteLinkCap
{
    public function __construct(private SiteLinkLimiter $limiter)
    {
    }

    /**
     * Lists the sites a link counts against: the one of its target URL, and the one that URL redirects to when it
     *  differs. None for a trusted link, an administrator or a caller presenting an access key.
     * @param string $finalUrl URL the target URL leads to, the same without a redirection (see LinkCheck).
     *
     * @return string[]
     *
     * @author Claude
     */
    private static function listSites(Caller $caller, Link $link, string $finalUrl): array
    {
        if ($caller->isAdmin || $caller->capabilities !== [] || $link->trust->granted) {
            return [];
        }

        return array_unique([TargetSite::fromUrl($link->url), TargetSite::fromUrl($finalUrl)]);
    }

    /**
     * Makes sure every site of the link can receive it, without counting anything: a link one of them refuses then
     *  takes nothing from the other.
     * @throws TooManyLinksToSite When a site has received its links of the day.
     *
     * @author Claude
     */
    public function check(Caller $caller, Link $link, string $finalUrl): void
    {
        foreach (self::listSites($caller, $link, $finalUrl) as $site) {
            $this->limiter->check($site);
        }
    }

    /**
     * Counts the link against each of its sites, once check() accepted it.
     * @throws TooManyLinksToSite When concurrent requests took the last link of a site meanwhile.
     *
     * @author Claude
     */
    public function consume(Caller $caller, Link $link, string $finalUrl): void
    {
        foreach (self::listSites($caller, $link, $finalUrl) as $site) {
            $this->limiter->consume($site);
        }
    }
}
