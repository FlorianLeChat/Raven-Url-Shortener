<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Shared\Caller;

/**
 * Follows how fast the visitors create links on the instance, all clients together, so an unusual rush makes the next
 *  ones cost more.
 *
 * @author Claude
 */
interface LinkCreationPace
{
    /**
     * Counts a link the caller creates. Those of an administrator or of an access key are left out: a batch they
     *  send is no rush of visitors.
     *
     * @author Claude
     */
    public function record(Caller $caller): void;
}
