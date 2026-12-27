<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\AccessKey\Entity\AccessKey;

/**
 * What the application cache keeps of an active access key (see AccessKeyCache): never its value nor its hash.
 */
final readonly class CachedAccessKey
{
    /**
     * @param list<string> $capabilities Values of AccessKeyCapability.
     * @param list<string> $allowedOrigins Browser origins of the key.
     * @param int|null $expiresAt Unix timestamp of the expiration date, null when the key never expires.
     * @param list<string> $assistantTools Values of AssistantTool the key is limited to, empty for no limit.
     */
    public function __construct(
        public string $id,
        public array $capabilities,
        public array $allowedOrigins,
        public ?int $expiresAt,
        public array $assistantTools = []
    ) {
    }

    /**
     * Keeps what the requests need of the key.
     */
    public static function fromAccessKey(AccessKey $accessKey): self
    {
        return new self(
            (string) $accessKey->id,
            $accessKey->capabilities,
            $accessKey->allowedOrigins,
            $accessKey->expiresAt?->getTimestamp(),
            $accessKey->assistantTools
        );
    }

    /**
     * Tells whether the key has expired since it was cached.
     */
    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= time();
    }
}
