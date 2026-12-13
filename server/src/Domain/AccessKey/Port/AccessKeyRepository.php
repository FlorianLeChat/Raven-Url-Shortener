<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Port;

use App\Domain\AccessKey\Entity\AccessKey;

/**
 * Storage of the access keys.
 */
interface AccessKeyRepository
{
    /**
     * Lists every key, the most recent first, revoked and expired ones included.
     *
     * @return AccessKey[]
     */
    public function findAllNewestFirst(): array;

    /**
     * Tells whether a key granting `admin` is neither revoked nor expired.
     *
     * @author Claude
     */
    public function hasActiveAdminKey(): bool;

    /**
     * Writes the new or changed key at once.
     */
    public function save(AccessKey $accessKey): void;
}
