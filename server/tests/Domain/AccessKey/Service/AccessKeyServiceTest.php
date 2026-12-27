<?php

declare(strict_types=1);

namespace App\Tests\Domain\AccessKey\Service;

use PHPUnit\Framework\TestCase;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\AccessKey\Port\AccessKeyRepository;
use App\Domain\AccessKey\Service\AccessKeyService;
use App\Domain\AccessKey\Exception\AccessKeyCacheStale;
use App\Domain\AccessKey\Port\AccessKeyCacheInvalidator;
use App\Domain\AccessKey\Exception\AccessKeyAlreadyRevoked;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Tests of AccessKeyService with a cache that fails to drop a revoked key, then drops it.
 *
 * @author Claude
 */
final class AccessKeyServiceTest extends TestCase
{
    public function testRevokeAgainClearsTheCache(): void
    {
        $failuresLeft = 2;
        $clearings = 0;

        $cacheInvalidator = $this->createStub(AccessKeyCacheInvalidator::class);
        $cacheInvalidator->method('forget')->willReturnCallback(
            static function () use (&$failuresLeft, &$clearings): void {
                if ($failuresLeft > 0) {
                    $failuresLeft--;

                    throw new AccessKeyCacheStale();
                }

                $clearings++;
            }
        );

        $repository = $this->createMock(AccessKeyRepository::class);
        $repository->expects(self::once())->method('save');

        $service = new AccessKeyService($this->createStub(ValidatorInterface::class), $repository, $cacheInvalidator);
        $accessKey = new AccessKey();
        $refusals = [];

        for ($call = 0; $call < 3; $call++) {
            try {
                $service->revokeAccessKey($accessKey);
            } catch (AccessKeyCacheStale | AccessKeyAlreadyRevoked $exception) {
                $refusals[] = $exception::class;
            }
        }

        self::assertSame(
            [AccessKeyCacheStale::class, AccessKeyCacheStale::class, AccessKeyAlreadyRevoked::class],
            $refusals
        );
        self::assertSame(1, $clearings);
        self::assertNotNull($accessKey->revokedAt);
    }
}
