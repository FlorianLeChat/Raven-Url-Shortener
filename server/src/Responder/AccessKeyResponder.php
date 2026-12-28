<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\SecretKey;
use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the responses of the access key endpoints, without the hash of a key. The clear value appears only
 *  in the response creating the key, the one request that knows it. `current` marks the key the request itself
 *  sends, which the API only lets rename (see AccessKeyService).
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class AccessKeyResponder
{
    /**
     * Describes the key.
     *
     * @param string $presentedKey Clear key the request sends.
     * @return array<string, mixed>
     */
    private static function normalize(AccessKey $accessKey, string $presentedKey = ''): array
    {
        return [
            'id' => $accessKey->id,
            'name' => $accessKey->name,
            'key' => $accessKey->plainKey,
            'capabilities' => $accessKey->capabilities,
            'allowedOrigins' => $accessKey->allowedOrigins,
            'assistantTools' => $accessKey->assistantTools,
            'active' => $accessKey->isActive(),
            'createdAt' => $accessKey->createdAt,
            'expiresAt' => $accessKey->expiresAt,
            'revokedAt' => $accessKey->revokedAt,
            'current' => $presentedKey !== '' && hash_equals($accessKey->key, SecretKey::hash($presentedKey))
        ];
    }

    /**
     * Answers the new key, with its clear value, and a 201 status.
     */
    public function created(AccessKey $accessKey): JsonResponse
    {
        return new JsonResponse(self::normalize($accessKey), Response::HTTP_CREATED);
    }

    /**
     * Answers the list of the keys.
     *
     * @param AccessKey[] $accessKeys
     * @param string $presentedKey Clear key the request sends.
     */
    public function list(array $accessKeys, string $presentedKey): JsonResponse
    {
        $normalize = static fn (AccessKey $accessKey): array => self::normalize($accessKey, $presentedKey);

        return new JsonResponse(array_map($normalize, $accessKeys), Response::HTTP_OK);
    }

    /**
     * Answers the revoked key.
     */
    public function revoked(AccessKey $accessKey): JsonResponse
    {
        return new JsonResponse(self::normalize($accessKey), Response::HTTP_OK);
    }

    /**
     * Answers the changed key.
     *
     * @param string $presentedKey Clear key the request sends.
     *
     * @author Claude
     */
    public function updated(AccessKey $accessKey, string $presentedKey): JsonResponse
    {
        return new JsonResponse(self::normalize($accessKey, $presentedKey), Response::HTTP_OK);
    }
}
