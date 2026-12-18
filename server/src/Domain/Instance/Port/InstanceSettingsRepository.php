<?php

declare(strict_types=1);

namespace App\Domain\Instance\Port;

use Closure;
use DateTimeImmutable;
use App\Domain\Instance\Entity\InstanceSettings;

/**
 * Storage of the settings of the instance.
 *
 * @author Claude
 */
interface InstanceSettingsRepository
{
    /**
     * Reads the stored settings, or the defaults, every feature open, when none were saved yet.
     *
     * @author Claude
     */
    public function get(): InstanceSettings;

    /**
     * Writes the settings at once.
     *
     * @author Claude
     */
    public function save(InstanceSettings $settings): void;

    /**
     * Uses the setup token in a single atomic write: it clears the token, but only while it is the one stored and
     *  has not expired, so two requests sending the same token never both set the instance up.
     *
     * @param string $tokenHash SHA-256 hash of the setup token the request sends.
     * @return bool Whether the token was used by this call.
     *
     * @author Claude
     */
    public function consumeSetupToken(string $tokenHash, DateTimeImmutable $now): bool;

    /**
     * Runs the operation in a single transaction: every write it makes is kept, or none when it throws.
     *
     * @template T
     * @param Closure(): T $operation
     * @return T What the operation returns.
     *
     * @author Claude
     */
    public function transactional(Closure $operation): mixed;
}
