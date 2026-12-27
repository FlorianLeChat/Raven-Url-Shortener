<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use LogicException;
use App\Domain\Shared\SecretKey;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\AccessKey\Exception\AccessKeyCacheStale;
use App\Domain\AccessKey\Port\AccessKeyCacheInvalidator;
use App\Infrastructure\Persistence\Repository\DoctrineAccessKeyRepository;

/**
 * Keeps the active access keys in the application cache (Valkey in production), so the requests sending one
 *  cost no database query. Entries are found by the hash of the key and hold a CachedAccessKey.
 * Only active keys are cached: an unknown, expired or revoked key reaches the database each time, as caching it would
 *  let random values fill the cache. This lookup runs before the rate limiter, which needs the key to know whether it
 *  grants `rate_limit_bypass`: an attempt over the limit is refused, but still costs one query on a unique index. A
 *  malformed value is refused before any lookup.
 * It also keeps the browser origins declared by the active keys granting `private_api`, which the preflight
 *  requests are checked against, as they never carry the key.
 * A creation or a revocation forgets the entries at once (see AccessKeyService); an expiration is checked
 *  at each read.
 */
final readonly class AccessKeyCache implements AccessKeyCacheInvalidator
{
    /**
     * Prefix of the entries, with the version of CachedAccessKey: an entry saved before a change of its properties
     *  would come back without the new ones.
     *
     * @author Claude
     */
    private const string KEY_PREFIX = 'access_key.v2.';

    private const string ORIGINS_KEY = 'access_key_origins';

    /**
     * Lifetime of an entry, in seconds: it bounds how long a key changed outside the API keeps its former state.
     */
    private const int LIFETIME = 3600;

    public function __construct(
        private CacheItemPoolInterface $cache,
        private DoctrineAccessKeyRepository $repository
    ) {
    }

    /**
     * Cache key of an access key, built from its hash: a cached entry never discloses the key.
     */
    private function getCacheKey(string $hash): string
    {
        return self::KEY_PREFIX . $hash;
    }

    /**
     * Finds the active key matching the clear value, from the cache or else from the database.
     * @throws InvalidArgumentException When the cache refuses the key, which never happens with a hash.
     */
    public function findActive(string $plainKey): ?CachedAccessKey
    {
        if (!SecretKey::isWellFormed($plainKey)) {
            return null;
        }

        $item = $this->cache->getItem($this->getCacheKey(SecretKey::hash($plainKey)));
        $cachedKey = $item->get();

        if (!$cachedKey instanceof CachedAccessKey || !$item->isHit()) {
            $accessKey = $this->repository->findOneByPlainKey($plainKey);

            if ($accessKey === null || !$accessKey->isActive()) {
                return null;
            }

            $cachedKey = CachedAccessKey::fromAccessKey($accessKey);

            $this->cache->save($item->set($cachedKey)->expiresAfter(self::LIFETIME));
        }

        return $cachedKey->isExpired() ? null : $cachedKey;
    }

    /**
     * Collects the origins of the active keys granting `private_api`, each with the latest expiration date
     *  of the keys declaring it (a Unix timestamp, null when one of them never expires).
     *
     * @return array<string, int|null>
     */
    private function collectDeclaredOrigins(): array
    {
        $origins = [];

        foreach ($this->repository->findActive() as $accessKey) {
            $grantsPrivateApi = in_array(AccessKeyCapability::PrivateApi->value, $accessKey->capabilities, true);
            $expiresAt = $accessKey->expiresAt?->getTimestamp();

            foreach ($grantsPrivateApi ? $accessKey->allowedOrigins : [] as $origin) {
                $current = array_key_exists($origin, $origins) ? $origins[$origin] : 0;
                $neverExpires = $expiresAt === null || $current === null;

                $origins[$origin] = $neverExpires ? null : max($current, $expiresAt);
            }
        }

        return $origins;
    }

    /**
     * Tells whether an active key granting `private_api` declares the browser origin.
     * @throws InvalidArgumentException When the cache refuses the key, which never happens with a constant.
     */
    public function isDeclaredOrigin(string $origin): bool
    {
        $item = $this->cache->getItem(self::ORIGINS_KEY);
        $origins = $item->get();

        if (!is_array($origins) || !$item->isHit()) {
            $origins = $this->collectDeclaredOrigins();

            $this->cache->save($item->set($origins)->expiresAfter(self::LIFETIME));
        }

        if (!array_key_exists($origin, $origins)) {
            return false;
        }

        $expiresAt = $origins[$origin];

        return $expiresAt === null || (is_int($expiresAt) && $expiresAt > time());
    }

    /**
     * Drops the entries the key feeds, its own and the declared origins, so a creation or a revocation applies
     *  to the next request.
     * The cache refuses a key only when it holds a reserved character, which neither a hash nor a constant does:
     *  the PSR-6 exception stays here, turned into a LogicException, so the domain never learns there is a cache.
     * A store that cannot be reached makes the pool answer false rather than throw: the entries may then survive,
     *  and come back with the store, so the change is reported as not applied yet.
     * @throws AccessKeyCacheStale When the pool could not drop the entries.
     */
    public function forget(AccessKey $accessKey): void
    {
        try {
            $isDeleted = $this->cache->deleteItems([$this->getCacheKey($accessKey->key), self::ORIGINS_KEY]);
        } catch (InvalidArgumentException $exception) {
            throw new LogicException($exception->getMessage(), previous: $exception);
        }

        if (!$isDeleted) {
            throw new AccessKeyCacheStale();
        }
    }
}
