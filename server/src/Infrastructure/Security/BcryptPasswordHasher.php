<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Link\Port\PasswordHasher;

/**
 * Hashes the passwords of the links with bcrypt at cost 13, about a quarter of a second.
 */
final readonly class BcryptPasswordHasher implements PasswordHasher
{
    private const int HASH_COST = 13;

    private const string HASH_ALGORITHM = PASSWORD_BCRYPT;

    public function hash(string $password): string
    {
        return password_hash($password, self::HASH_ALGORITHM, ['cost' => self::HASH_COST]);
    }

    public function verify(string $hashedPassword, string $plainPassword): bool
    {
        return password_verify($plainPassword, $hashedPassword);
    }

    public function needsRehash(string $hashedPassword): bool
    {
        return password_needs_rehash($hashedPassword, self::HASH_ALGORITHM, ['cost' => self::HASH_COST]);
    }
}
