<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\LinkCreationPace;
use App\Domain\Link\Exception\TooManyLinks;
use App\Domain\Link\Exception\TooManyLinksToSite;

/**
 * Counts a new link, or a link given a new target URL: against the client, against its site, then in the pace of the
 *  instance. The client is counted before the site, so one that has none left takes nothing from the site.
 *
 * @author Claude
 */
final readonly class NewLinkCount
{
    public function __construct(
        private SiteLinkCap $siteCap,
        private LinkCreationPace $pace,
        private LinkCreationAccess $creationAccess
    ) {
    }

    /**
     * @param string $finalUrl URL the target URL leads to, the same without a redirection (see LinkCheck).
     * @throws TooManyLinksToSite When the site of the link has received its links of the day.
     * @throws TooManyLinks When the client has used its links of the day.
     *
     * @author Claude
     */
    public function consume(Caller $caller, Link $link, string $finalUrl): void
    {
        $this->siteCap->check($caller, $link, $finalUrl);
        $this->creationAccess->consume($caller);
        $this->siteCap->consume($caller, $link, $finalUrl);
        $this->pace->record($caller);
    }

    /**
     * Refuses a change of a link once the client has none left, without counting it.
     * @throws TooManyLinks When the client has used its links of the day.
     *
     * @author Claude
     */
    public function checkChange(Caller $caller): void
    {
        $this->creationAccess->checkChange($caller);
    }

    /**
     * Counts a change that keeps the target URL against the client alone: the site receives nothing new.
     * @throws TooManyLinks When the client has used its links of the day.
     *
     * @author Claude
     */
    public function consumeChange(Caller $caller): void
    {
        $this->creationAccess->consume($caller);
    }
}
