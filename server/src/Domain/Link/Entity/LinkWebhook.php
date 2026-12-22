<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Link\Enum\WebhookFormat;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Endpoint where the creator of a link receives the events of the link they subscribed to (see LinkEvent).
 * It belongs to the API key of the link: a webhook needs API management, and deleting the key deletes it.
 * The secret signs every request: unlike an API key, the API needs it back to sign, so it is stored encrypted
 *  rather than hashed (see EncryptedStringType). Only a webhook of the generic format is signed: the secret of any
 *  other is empty (see WebhookFormat).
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

    /**
     * Body the endpoint expects: the event of Raven, or a message of the service it belongs to.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 16, enumType: WebhookFormat::class, options: ['default' => 'generic'])]
    public WebhookFormat $format = WebhookFormat::Generic;

    /**
     * Language of the messages, that of the request that set the webhook. The generic format carries no text.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 2, options: ['default' => 'en'])]
    public string $locale = 'en';

    #[ORM\Column(type: EncryptedStringType::NAME, length: 255)]
    public string $secret;

    /**
     * Set, never persisted, when the factory generated the secret during this request:
     *  the response of that request is the one place it is disclosed.
     */
    public bool $isSecretNew = false;

    /**
     * Set, never persisted, when this request changed the URL or the format: the endpoint must prove it accepts the
     *  events before the link is saved (see DestinationCheck).
     *
     * @author Claude
     */
    public bool $needsVerification = false;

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
