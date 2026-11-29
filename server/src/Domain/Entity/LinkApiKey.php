<?php

namespace App\Domain\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Infrastructure\Repository\LinkApiKeyRepository;

/**
 * Key granting access to the management API of a single link.
 * Only its SHA-256 hash is stored: the clear value is known to the request that created it, then lost.
 * It expires three months after its creation and is rotated by the `app:api-keys-rotation` command.
 */
#[ORM\Entity(repositoryClass: LinkApiKeyRepository::class)]
class LinkApiKey
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\OneToOne(inversedBy: 'apiKey')]
    #[ORM\JoinColumn(nullable: false)]
    public Link $link;

    #[ORM\Column(type: Types::STRING, length: 64)]
    public string $key;

    /**
     * Clear value of the key, set only by the factory that generated it and never persisted:
     *  a key read from the database has none.
     */
    public ?string $plainKey = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public DateTimeImmutable $expiresAt;

    /**
     * Generates the identifier and stamps the creation date.
     */
    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Serializes the key with the link it belongs to.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'link' => $this->link->toArray(),
            'createdAt' => $this->createdAt,
            'updatedAt' => $this->updatedAt,
            'expiresAt' => $this->expiresAt
        ];
    }
}
