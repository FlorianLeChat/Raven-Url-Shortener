<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

/**
 * Pauses the checks of the target URLs while the threat intelligence service is down, so a request does not wait for
 *  an answer that will not come.
 *
 * @author Claude
 */
interface ThreatCheckCircuit
{
    /**
     * Tells whether the checks are paused.
     *
     * @author Claude
     */
    public function isPaused(): bool;

    /**
     * Counts a check without an answer, and pauses the next ones after several in a row.
     *
     * @author Claude
     */
    public function recordOutage(): void;

    /**
     * Clears the count after an answer.
     *
     * @author Claude
     */
    public function recordAnswer(): void;
}
