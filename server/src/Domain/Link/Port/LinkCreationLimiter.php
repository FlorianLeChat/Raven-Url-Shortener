<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Exception\TooManyLinks;

/**
 * Limits the links each client may create or change a day, so nobody fills the instance or takes its slugs in bulk.
 *
 * @author Claude
 */
interface LinkCreationLimiter
{
    /**
     * Makes sure the client of the request has a link left, without counting one: a refused link then costs neither the
     *  hash of its password nor a request to its target URL.
     * @throws TooManyLinks When the client has none left, with the seconds until the next one.
     *
     * @author Claude
     */
    public function check(): void;

    /**
     * Counts a link, or a change of one, against the client of the request, right before it is saved.
     * @throws TooManyLinks When concurrent requests took the last one meanwhile.
     *
     * @author Claude
     */
    public function consume(): void;

    /**
     * Counts an action against the client of the request without ever refusing it.
     *
     * @author Claude
     */
    public function record(): void;
}
