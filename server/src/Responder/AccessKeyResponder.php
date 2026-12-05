<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the responses of the access key endpoints, without the hash of a key. The clear value appears only
 *  in the response creating the key, the one request that knows it.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class AccessKeyResponder
{
    /**
     * Describes the key.
     *
     * @return array<string, mixed>
     */
    private static function normalize(AccessKey $accessKey): array
    {
        return [
            'id' => $accessKey->id,
            'name' => $accessKey->name,
            'key' => $accessKey->plainKey,
            'capabilities' => $accessKey->capabilities,
            'allowedOrigins' => $accessKey->allowedOrigins,
            'active' => $accessKey->isActive(),
            'createdAt' => $accessKey->createdAt,
            'expiresAt' => $accessKey->expiresAt,
            'revokedAt' => $accessKey->revokedAt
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
     */
    public function list(array $accessKeys): JsonResponse
    {
        return new JsonResponse(array_map(self::normalize(...), $accessKeys), Response::HTTP_OK);
    }

    /**
     * Answers the revoked key.
     */
    public function revoked(AccessKey $accessKey): JsonResponse
    {
        return new JsonResponse(self::normalize($accessKey), Response::HTTP_OK);
    }
}
