<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Endpoint where the creator of a link receives the events of the link they subscribed to (see LinkEvent).
 * It belongs to the API key of the link: a webhook needs API management, and deleting the key deletes it.
 * The secret signs every request: unlike an API key, the API needs it back to sign, so it is stored encrypted
 *  rather than hashed (see EncryptedStringType).
 * Its events and failures follow LinkEventSubscription.
 */
#[ORM\Entity]
class LinkWebhook
{
    use LinkEventSubscription;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\Column(type: Types::STRING, length: 2048)]
    #[Assert\Url(protocols: ['https'], requireTld: true)]
    #[Assert\Length(max: 2048)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $url;

    #[ORM\Column(type: EncryptedStringType::NAME, length: 255)]
    public string $secret;

    /**
     * Set, never persisted, when the factory generated the secret during this request:
     *  the response of that request is the one place it is disclosed.
     */
    public bool $isSecretNew = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    /**
     * Generates the identifier and stamps the creation date.
     */
    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
    }
}
