<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Service;

use Random\RandomException;
use App\Domain\Shared\SecretKey;
use App\Domain\Shared\ExpirationDate;
use App\Domain\Shared\ValidationFailed;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\AccessKey\Exception\AccessKeyInUse;
use App\Domain\AccessKey\Factory\AccessKeyFactory;
use App\Domain\AccessKey\Port\AccessKeyRepository;
use App\Domain\AccessKey\Exception\AccessKeyExpired;
use App\Domain\AccessKey\Exception\AccessKeyCacheStale;
use App\Domain\AccessKey\Port\AccessKeyCacheInvalidator;
use App\Domain\AccessKey\Exception\AccessKeyAlreadyRevoked;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Creates, lists, rotates, updates and revokes the access keys on behalf of an administrator
 *  (see AdminRouteListener).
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
     * @param list<string> $assistantTools Tools the key is limited to on the MCP server, empty for no limit.
     * @throws ValidationFailed When a value breaks a constraint of AccessKey, or the date cannot be parsed.
     * @throws AccessKeyCacheStale When the key is saved but the cache could not drop the origins it held.
     * @throws RandomException
     */
    public function createAccessKey(
        string $name,
        array $capabilities,
        array $allowedOrigins,
        string $expiration,
        array $assistantTools = []
    ): AccessKey {
        $expiresAt = ExpirationDate::parse($expiration);

        $accessKey = AccessKeyFactory::create($name, $capabilities, $allowedOrigins, $expiresAt, $assistantTools);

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
     * @throws AccessKeyAlreadyRevoked When the key has already been revoked.
     */
    private static function checkNotRevoked(AccessKey $accessKey): void
    {
        if ($accessKey->revokedAt !== null) {
            throw new AccessKeyAlreadyRevoked();
        }
    }

    /**
     * Refuses to revoke the key the request itself sends or to change its rights, so an administrator never locks
     *  themselves out.
     *
     * @param string $presentedKey Clear key the request sends, empty for the console.
     * @throws AccessKeyInUse When the key is the one the request sends.
     *
     * @author Claude
     */
    private static function checkNotInUse(AccessKey $accessKey, string $presentedKey): void
    {
        if ($presentedKey !== '' && hash_equals($accessKey->key, SecretKey::hash($presentedKey))) {
            throw new AccessKeyInUse();
        }
    }

    /**
     * Revokes the key: the requests sending it are refused from then on, its cached entry included,
     *  and it stays listed.
     * A key already revoked is refused once its cached entry is dropped again, so a revocation whose cache could not
     *  be cleared is completed by a second call.
     * @param string $presentedKey Clear key the request sends, empty for the console.
     * @throws AccessKeyAlreadyRevoked When the key has already been revoked.
     * @throws AccessKeyInUse When the key is the one the request sends.
     * @throws AccessKeyCacheStale When the revocation is saved but the cache may still hold the key as active.
     */
    public function revokeAccessKey(AccessKey $accessKey, string $presentedKey = ''): AccessKey
    {
        if ($accessKey->revokedAt !== null) {
            $this->cacheInvalidator->forget($accessKey);

            throw new AccessKeyAlreadyRevoked();
        }

        self::checkNotInUse($accessKey, $presentedKey);

        AccessKeyFactory::revoke($accessKey);

        $this->repository->save($accessKey);
        $this->cacheInvalidator->forget($accessKey);

        return $accessKey;
    }

    /**
     * Replaces a key whose value leaked: a new key gets its name, capabilities, origins and tools, and the key is revoked.
     *  Called by the console (see AccessKeyCommand). The returned key holds its clear value, never disclosed again.
     *
     * @param string|null $expiration Any date understood by PHP, empty when the new key never expires,
     *  null to keep the expiration date of the key.
     * @throws AccessKeyAlreadyRevoked When the key has already been revoked.
     * @throws ValidationFailed When the expiration date breaks a constraint of AccessKey or cannot be parsed.
     * @throws AccessKeyCacheStale When the new key is saved but the cache may still hold the former one as active.
     * @throws RandomException
     */
    public function rotateAccessKey(AccessKey $accessKey, ?string $expiration): AccessKey
    {
        self::checkNotRevoked($accessKey);

        $expiresAt = $expiration !== null ? ExpirationDate::parse($expiration) : $accessKey->expiresAt;
        $newKey = AccessKeyFactory::create(
            $accessKey->name,
            $accessKey->capabilities,
            $accessKey->allowedOrigins,
            $expiresAt,
            $accessKey->assistantTools
        );

        ValidationFailed::throwOnViolations($this->validator->validate($newKey));

        $this->repository->save($newKey);
        $this->revokeAccessKey($accessKey);

        return $newKey;
    }

    /**
     * Changes the name, the capabilities, the origins, the expiration date or the tools of a key, keeping its value.
     *  Called by the console (see AccessKeyCommand) and the API (see UpdateAccessKeyAction). A null value leaves its
     *  field as it is. An expired key is left as it is: a new one replaces it. The key the request sends may only be
     *  renamed, which locks nobody out.
     *
     * @param list<string>|null $capabilities
     * @param list<string>|null $allowedOrigins
     * @param string|null $expiration Any date understood by PHP, empty when the key never expires.
     * @param string $presentedKey Clear key the request sends, empty for the console.
     * @param list<string>|null $assistantTools Tools the key is limited to on the MCP server, empty for no limit.
     * @param string|null $name New name of the key.
     * @throws AccessKeyAlreadyRevoked When the key has already been revoked.
     * @throws AccessKeyExpired When the key has expired.
     * @throws AccessKeyInUse When anything but the name changes on the key the request sends.
     * @throws ValidationFailed When a value breaks a constraint of AccessKey, or the date cannot be parsed.
     * @throws AccessKeyCacheStale When the change is saved but the cache may still hold the former state of the key.
     */
    public function updateAccessKey(
        AccessKey $accessKey,
        ?array $capabilities,
        ?array $allowedOrigins,
        ?string $expiration,
        string $presentedKey = '',
        ?array $assistantTools = null,
        ?string $name = null
    ): AccessKey {
        self::checkNotRevoked($accessKey);

        if (!$accessKey->isActive()) {
            throw new AccessKeyExpired();
        }

        $rights = [$capabilities, $allowedOrigins, $expiration, $assistantTools];
        $isRenameOnly = $name !== null && array_filter($rights, 'is_null') === $rights;

        if (!$isRenameOnly) {
            self::checkNotInUse($accessKey, $presentedKey);
        }

        $accessKey->name = $name !== null ? trim($name) : $accessKey->name;
        $accessKey->capabilities = $capabilities ?? $accessKey->capabilities;
        $accessKey->assistantTools = $assistantTools ?? $accessKey->assistantTools;
        $accessKey->allowedOrigins = AccessKeyFactory::normalizeOrigins($allowedOrigins ?? $accessKey->allowedOrigins);
        $accessKey->expiresAt = $expiration !== null ? ExpirationDate::parse($expiration) : $accessKey->expiresAt;

        ValidationFailed::throwOnViolations($this->validator->validate($accessKey));

        $this->repository->save($accessKey);
        $this->cacheInvalidator->forget($accessKey);

        return $accessKey;
    }
}
