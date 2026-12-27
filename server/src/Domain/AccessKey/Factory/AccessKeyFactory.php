<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Factory;

use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Shared\SecretKey;
use App\Domain\AccessKey\Entity\AccessKey;

/**
 * Creates and revokes the access keys, and normalizes their origins.
 */
final class AccessKeyFactory
{
    /**
     * Writes the origins as browsers send them: lowercase, without trailing slash.
     *
     * @param list<string> $allowedOrigins
     * @return list<string>
     */
    public static function normalizeOrigins(array $allowedOrigins): array
    {
        return array_map(static fn (string $origin) => strtolower(rtrim(trim($origin), '/')), $allowedOrigins);
    }

    /**
     * Creates a key with a random value. The clear value stays on the returned key for the creation response only.
     *
     * @param list<string> $capabilities Values of AccessKeyCapability, checked by the constraints of AccessKey.
     * @param list<string> $allowedOrigins Browser origins of the key, checked by the constraints of AccessKey.
     * @param DateTimeImmutable|null $expiresAt Null, the key never expires.
     * @param list<string> $assistantTools Values of AssistantTool, checked by the constraints of AccessKey.
     * @throws RandomException
     */
    public static function create(
        string $name,
        array $capabilities,
        array $allowedOrigins,
        ?DateTimeImmutable $expiresAt,
        array $assistantTools = []
    ): AccessKey {
        $plainKey = SecretKey::generate();

        $accessKey = new AccessKey();
        $accessKey->name = trim($name);
        $accessKey->key = SecretKey::hash($plainKey);
        $accessKey->plainKey = $plainKey;
        $accessKey->capabilities = $capabilities;
        $accessKey->allowedOrigins = self::normalizeOrigins($allowedOrigins);
        $accessKey->expiresAt = $expiresAt;
        $accessKey->assistantTools = $assistantTools;

        return $accessKey;
    }

    /**
     * Stamps the revocation date: from then on, the key is refused.
     */
    public static function revoke(AccessKey $accessKey): AccessKey
    {
        $accessKey->revokedAt = new DateTimeImmutable();

        return $accessKey;
    }
}
