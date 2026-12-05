<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

/**
 * Hashes the passwords of the links and checks them against their hash.
 */
interface PasswordHasher
{
    /**
     * Hashes a plain password.
     */
    public function hash(string $password): string;

    /**
     * Tells whether the plain password matches the stored hash.
     */
    public function verify(string $hashedPassword, string $plainPassword): bool;

    /**
     * Tells whether a stored hash was made with other settings than the current ones, so the next successful
     *  check writes it again.
     */
    public function needsRehash(string $hashedPassword): bool;
}
