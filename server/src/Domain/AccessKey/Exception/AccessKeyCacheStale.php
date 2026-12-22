<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Exception;

use App\Domain\Shared\DependencyFailed;

/**
 * Failure to drop what a cache holds about an access key after its change was saved: the former state of the key,
 *  active included after a revocation, may still apply until the cached entry expires.
 *
 * @author Claude
 */
final class AccessKeyCacheStale extends DependencyFailed
{
    public function __construct()
    {
        parent::__construct('cache_stale', translationDomain: 'access_key');
    }
}
