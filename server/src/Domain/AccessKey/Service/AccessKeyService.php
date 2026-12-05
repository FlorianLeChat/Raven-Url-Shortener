<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Service;

use Random\RandomException;
use App\Domain\Shared\ExpirationDate;
use App\Domain\Shared\ValidationFailed;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\AccessKey\Port\AccessKeyRepository;
use App\Domain\AccessKey\Factory\AccessKeyFactory;
use App\Domain\AccessKey\Port\AccessKeyCacheInvalidator;
use App\Domain\AccessKey\Exception\AccessKeyAlreadyRevoked;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Creates, lists and revokes the access keys on behalf of an administrator (see AdminRouteListener).
 */
final readonly class AccessKeyService
{
    public function __construct(
        private ValidatorInterface $validator,
        private AccessKeyRepository $repository,
        private AccessKeyCacheInvalidator $cacheInvalidator
    ) {
    }

    /**
     * Creates a key, for the API (see CreateAccessKeyAction) or the console (see AccessKeyCommand).
     * The returned key holds its clear value, never disclosed again.
     * The cached origins are refreshed, so a browser can call from the new origins at once.
     *
     * @param list<string> $capabilities
     * @param list<string> $allowedOrigins
     * @param string $expiration Any date understood by PHP, empty when the key never expires.
     * @throws ValidationFailed When a value breaks a constraint of AccessKey, or the date cannot be parsed.
     * @throws RandomException
     */
    public function createAccessKey(
        string $name,
        array $capabilities,
        array $allowedOrigins,
        string $expiration
    ): AccessKey {
        $expiresAt = ExpirationDate::parse($expiration);

        $accessKey = AccessKeyFactory::create($name, $capabilities, $allowedOrigins, $expiresAt);

        ValidationFailed::throwOnViolations($this->validator->validate($accessKey));

        $this->repository->save($accessKey);
        $this->cacheInvalidator->forget($accessKey);

        return $accessKey;
    }

    /**
     * Lists every key, the most recent first, revoked and expired ones included.
     *
     * @return AccessKey[]
     */
    public function listAccessKeys(): array
    {
        return $this->repository->findAllNewestFirst();
    }

    /**
     * Revokes the key: the requests sending it are refused from then on, its cached entry included,
     *  and it stays listed.
     * @throws AccessKeyAlreadyRevoked When the key has already been revoked.
     */
    public function revokeAccessKey(AccessKey $accessKey): AccessKey
    {
        if ($accessKey->revokedAt !== null) {
            throw new AccessKeyAlreadyRevoked();
        }

        AccessKeyFactory::revoke($accessKey);

        $this->repository->save($accessKey);
        $this->cacheInvalidator->forget($accessKey);

        return $accessKey;
    }
}
