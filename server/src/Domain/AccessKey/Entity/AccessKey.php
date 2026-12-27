<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Key an administrator hands to a trusted person, sent in the `X-RVN-Api-Key` header instead of sharing
 *  the private API key or an administrator API key. Each key grants its own capabilities (see AccessKeyCapability);
 *  a key granting `admin` is itself an administrator API key, sent as `Authorization: Bearer <key>`.
 * Only its SHA-256 hash is stored: the clear value is known to the request that created it, then lost.
 * A key stops working once it expires or is revoked; a revoked key stays listed to keep track of it.
 */
#[ORM\Entity]
class AccessKey
{
    /**
     * Shape of an origin as browsers send it in the `Origin` header: a lowercase scheme and host, an optional port,
     *  no path.
     */
    private const string ORIGIN_PATTERN = '/^https?:\/\/[a-z0-9.-]+(:\d{1,5})?$/';

    private const int MAX_ALLOWED_ORIGINS = 10;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\Column(type: Types::STRING, length: 100)]
    #[Assert\Length(max: 100)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $name;

    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    public string $key;

    /**
     * Clear value of the key, set only by the factory that generated it and never persisted:
     *  a key read from the database has none.
     */
    public ?string $plainKey = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\Count(min: 1)]
    #[Assert\Unique]
    #[Assert\Choice(callback: [AccessKeyCapability::class, 'values'], multiple: true)]
    public array $capabilities = [];

    /**
     * Browser origins allowed to call a private API with the key, read only when it grants `private_api`.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\Count(max: self::MAX_ALLOWED_ORIGINS)]
    #[Assert\Unique]
    #[Assert\All([new Assert\Regex(pattern: self::ORIGIN_PATTERN)])]
    public array $allowedOrigins = [];

    /**
     * Tools an AI assistant connected with the key may call, among those the instance opens; empty, all of them. The
     *  endpoints of the API ignore it: whoever holds the key itself keeps its capabilities there.
     *
     * @var list<string>
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\Unique]
    #[Assert\Choice(callback: [AssistantTool::class, 'values'], multiple: true)]
    public array $assistantTools = [];

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    #[Assert\Range(min: 'tomorrow', max: '+1 year')]
    public ?DateTimeImmutable $expiresAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $revokedAt = null;

    /**
     * Generates the identifier and stamps the creation date.
     */
    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Tells whether the key is still accepted: neither revoked nor expired.
     * A key without expiration date never expires.
     */
    public function isActive(): bool
    {
        $isExpired = $this->expiresAt !== null && $this->expiresAt <= new DateTimeImmutable();

        return $this->revokedAt === null && !$isExpired;
    }
}
