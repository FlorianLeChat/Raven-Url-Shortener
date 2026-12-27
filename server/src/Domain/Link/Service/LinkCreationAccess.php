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
        $this->checkChange($caller);
    }

    /**
     * Refuses a change of a link before any work on it, without counting it, whether the instance accepts new links or
     *  not.
     * @throws TooManyLinks When the client has used its actions of the day.
     *
     * @author Claude
     */
    public function checkChange(Caller $caller): void
    {
        if (!$caller->isAdmin) {
            $this->limiter->check();
        }
    }

    /**
     * Counts one action against the client, right before it is saved: a new link, a change of its fields, a new slug or
     *  UUID, or a trust request. Disabling, enabling and deleting a link never count, so its owner can always stop it.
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

    /**
     * Counts one action that is never refused, such as replacing a management key: a leaked key must be replaced even
     *  once the client has used its actions of the day.
     *
     * @author Claude
     */
    public function record(Caller $caller): void
    {
        if (!$caller->isAdmin) {
            $this->limiter->record();
        }
    }
}
