<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Exception\TooManyLinks;
use App\Domain\Link\Port\LinkCreationLimiter;
use App\Domain\Instance\Exception\LinkCreationDisabled;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Decides whether a caller may create a link: the instance accepts new links, and the client has some left for the day
 *  (see LinkCreationLimiter). The administrator always may.
 *
 * @author Claude
 */
final readonly class LinkCreationAccess
{
    public function __construct(
        private LinkCreationLimiter $limiter,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Refuses the caller before any work on the link, without counting it: a refused link then costs neither the hash
     *  of its password nor a request to its target URL.
     * @throws LinkCreationDisabled When the creation of links is closed.
     * @throws TooManyLinks When the client has created its links of the day.
     *
     * @author Claude
     */
    public function check(Caller $caller): void
    {
        $this->instanceSettings->ensureLinkCreation($caller);

        if (!$caller->isAdmin) {
            $this->limiter->check();
        }
    }

    /**
     * Counts the link against the client, right before it is saved. A new custom slug counts as a link too (see
     *  SlugAvailability::takeForRename()), and so does a new target URL (see LinkCheck::checkChange()).
     * @throws TooManyLinks When concurrent requests took the last one meanwhile.
     *
     * @author Claude
     */
    public function consume(Caller $caller): void
    {
        if (!$caller->isAdmin) {
            $this->limiter->consume();
        }
    }
}
