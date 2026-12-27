<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\Collection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Doctrine\Common\Collections\ArrayCollection;
use App\Infrastructure\Validator\DeliverableEmail;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Key granting access to the management API of one or more links: it always manages at least one, and is deleted with
 *  its last link (see ApiKeyRepository::removeEmptied()).
 * Only its SHA-256 hash is stored: the clear value is known to the request that created it, then lost.
 * It expires a few months after its creation or its last rotation, asked by its owner (see ManagementKeySettings). Once
 *  expired, it is refused everywhere but on its own rotation during its grace period, after which the
 *  `app:api-keys-rotation` command replaces it.
 * The webhook and the MQTT broker belong to the key: one configuration covers every link of the key, and goes away
 *  with it.
 * Its owner may leave an address to be reminded by email before the key expires, once they confirmed it from the
 *  email sent to it: the address is stored encrypted, with the language of the request that set it, and goes away
 *  with the key. An address left unconfirmed for REMINDER_CONFIRMATION_DAYS is erased (see ReminderEmailCleanup).
 * Its expiration date is indexed for the rotation, the request date of its reminder for that cleanup, and the
 *  confirmation token, which the keys set to one address while its confirmation waited share.
 *
 * @author Florian Trayon
 */
#[ORM\Entity]
#[ORM\Index(name: 'link_api_key_expires_at_idx', fields: ['expiresAt'])]
#[ORM\Index(name: 'link_api_key_reminder_requested_at_idx', fields: ['reminderRequestedAt'])]
#[ORM\Index(name: 'link_api_key_reminder_token_idx', fields: ['reminderToken'])]
class LinkApiKey
{
    /**
     * Days the owner has to confirm a reminder address before it is erased.
     *
     * @author Claude
     */
    public const int REMINDER_CONFIRMATION_DAYS = 7;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    /**
     * Links the key manages, the oldest first, to be read only: Link::$apiKey is the owning side of the relation,
     *  so a link joins or leaves the key through it.
     *
     * @var Collection<int, Link>
     *
     * @author Claude
     */
    #[ORM\OneToMany(targetEntity: Link::class, mappedBy: 'apiKey')]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    public private(set) Collection $links;

    /**
     * Unique, since the creation of a link and the attachment of a link find the key by its hash.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    public string $key;

    /**
     * Clear value of the key, set only by the factory that generated it and never persisted:
     *  a key read from the database has none.
     */
    public ?string $plainKey = null;

    /**
     * Owning side of the relation, so the webhook is loaded only when read: Doctrine loads the inverse side
     *  of a one-to-one relation with every key. A webhook dropped from its key is deleted.
     */
    #[ORM\OneToOne(
        targetEntity: LinkWebhook::class,
        cascade: ["persist", "remove"],
        orphanRemoval: true
    )]
    #[ORM\JoinColumn(nullable: true)]
    #[Assert\Valid]
    public ?LinkWebhook $webhook = null;

    /**
     * Owning side of the relation, like the webhook.
     */
    #[ORM\OneToOne(
        targetEntity: LinkMqttBroker::class,
        cascade: ["persist", "remove"],
        orphanRemoval: true
    )]
    #[ORM\JoinColumn(nullable: true)]
    #[Assert\Valid]
    public ?LinkMqttBroker $mqttBroker = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public DateTimeImmutable $expiresAt;

    /**
     * Address receiving the reminders of the expiration, null when the owner left none.
     */
    #[ORM\Column(type: EncryptedStringType::NAME, length: 255, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 100)]
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\NoSuspiciousCharacters]
    #[DeliverableEmail(changeFlag: 'isReminderChanged')]
    public ?string $reminderEmail = null;

    /**
     * Set, never persisted, when this request changed the reminder address: its domain is then looked up before the
     *  link is saved.
     *
     * @author Claude
     */
    public bool $isReminderChanged = false;

    /**
     * Language of the request that set the address, the language of its emails.
     */
    #[ORM\Column(type: Types::STRING, length: 2, nullable: true)]
    public ?string $reminderLocale = null;

    /**
     * SHA-256 hash of the token confirming the address, shared by the keys of one confirmation email, null once
     *  it is confirmed.
     */
    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    public ?string $reminderToken = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $reminderRequestedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $reminderConfirmedAt = null;

    /**
     * Generates the identifier and stamps the creation date.
     *
     * @author Florian Trayon
     */
    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->links = new ArrayCollection();
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Oldest link of the key, which stands for it where a single link is named, null for a key saved without any.
     *
     * @author Claude
     */
    public function getOldestLink(): ?Link
    {
        return $this->links->first() ?: null;
    }

    /**
     * Slugs of the links of the key, the oldest first.
     *
     * @return list<string>
     *
     * @author Claude
     */
    public function getSlugs(): array
    {
        return array_values($this->links->map(static fn (Link $link): string => $link->slug)->toArray());
    }

    /**
     * Tells whether the key has expired: it then only serves its own rotation, until getRotationDeadline().
     *
     * @author Claude
     */
    public function isExpired(): bool
    {
        return $this->expiresAt <= new DateTimeImmutable();
    }

    /**
     * Last moment the owner can rotate the expired key: the end of its grace period.
     * @param DateInterval $gracePeriod Length of that period (see ManagementKeySettings).
     *
     * @author Claude
     */
    public function getRotationDeadline(DateInterval $gracePeriod): DateTimeImmutable
    {
        return $this->expiresAt->add($gracePeriod);
    }

    /**
     * Tells whether the reminders of the expiration reach a confirmed address.
     *
     * @author Claude
     */
    public function hasConfirmedReminder(): bool
    {
        return $this->reminderEmail !== null && $this->reminderConfirmedAt !== null;
    }

    /**
     * Forgets the reminder address, its language and its confirmation.
     *
     * @author Claude
     */
    public function clearReminder(): void
    {
        $this->reminderEmail = null;
        $this->reminderLocale = null;
        $this->reminderToken = null;
        $this->reminderRequestedAt = null;
        $this->reminderConfirmedAt = null;
    }
}
