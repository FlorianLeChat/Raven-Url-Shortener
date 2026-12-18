<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Port;

use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\AccessKey\Exception\AccessKeyCacheStale;

/**
 * Drops what a cache holds about an access key once it changes, so the next request reads it again.
 */
interface AccessKeyCacheInvalidator
{
    /**
     * Forgets the cached entry of the key and the cached origins of the active keys.
     * @throws AccessKeyCacheStale When the cache could not drop them.
     */
    public function forget(AccessKey $accessKey): void;
}
