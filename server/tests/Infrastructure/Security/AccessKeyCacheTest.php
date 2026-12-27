<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use LogicException;
use App\Domain\Shared\SecretKey;
use Psr\Cache\CacheItemPoolInterface;
use App\Tests\Mock\UnreachableCachePool;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Infrastructure\Security\AccessKeyCache;
use App\Infrastructure\Security\CachedAccessKey;
use App\Domain\AccessKey\Exception\AccessKeyCacheStale;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Infrastructure\Persistence\Repository\DoctrineAccessKeyRepository;

/**
 * Tests of AccessKeyCache with entries written in the cache for keys the database does not hold, with a key
 *  the cache refuses, and with a cache that cannot be reached.
 */
final class AccessKeyCacheTest extends KernelTestCase
{
    public function testFindActiveReadsTheCache(): void
    {
        $container = self::getContainer();
        $pool = $container->get(CacheItemPoolInterface::class);
        $accessKeyCache = $container->get(AccessKeyCache::class);

        $activeKey = SecretKey::generate();
        $expiredKey = SecretKey::generate();

        $pool->save($pool->getItem('access_key.v2.' . SecretKey::hash($activeKey))->set(
            new CachedAccessKey('cached', ['trusted_links'], [], time() + 60)
        ));
        $pool->save($pool->getItem('access_key.v2.' . SecretKey::hash($expiredKey))->set(
            new CachedAccessKey('expired', ['trusted_links'], [], time() - 60)
        ));

        self::assertSame('cached', $accessKeyCache->findActive($activeKey)?->id);
        self::assertNull($accessKeyCache->findActive($expiredKey));
        self::assertNull($accessKeyCache->findActive('malformed-key'));

        $refusedKey = new AccessKey();
        $refusedKey->key = '{reserved}';

        $this->expectException(LogicException::class);

        $accessKeyCache->forget($refusedKey);
    }

    public function testForgetFailsWhenTheCacheIsUnreachable(): void
    {
        $repository = self::getContainer()->get(DoctrineAccessKeyRepository::class);
        $accessKeyCache = new AccessKeyCache(new UnreachableCachePool(), $repository);

        $accessKey = new AccessKey();
        $accessKey->key = SecretKey::hash(SecretKey::generate());

        $this->expectException(AccessKeyCacheStale::class);

        $accessKeyCache->forget($accessKey);
    }
}
