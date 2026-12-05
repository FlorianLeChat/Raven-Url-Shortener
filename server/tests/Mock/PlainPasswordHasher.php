<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use App\Domain\Link\Port\PasswordHasher;

/**
 * Password hasher of the domain tests: it marks the password instead of hashing it, so a test reads the result
 *  without the cost of bcrypt.
 */
final readonly class PlainPasswordHasher implements PasswordHasher
{
    private const string PREFIX = 'hashed:';

    public function hash(string $password): string
    {
        return self::PREFIX . $password;
    }

    public function verify(string $hashedPassword, string $plainPassword): bool
    {
        return $hashedPassword === self::PREFIX . $plainPassword;
    }

    public function needsRehash(string $hashedPassword): bool
    {
        return false;
    }
}
