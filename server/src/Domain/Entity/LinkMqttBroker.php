<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Infrastructure\Doctrine\EncryptedStringType;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Repository\LinkMqttBrokerRepository;

/**
 * MQTT broker where the creator of a link receives the events of the link they subscribed to (see LinkEvent),
 *  published on `<topic>/<event>`, such as `home/raven/visited`.
 * It belongs to the API key of the link, like the webhook: it needs API management, and deleting the key deletes it.
 * The connection always uses TLS. The password is stored encrypted, since the API needs it back to connect
 *  (see EncryptedStringType), and never appears in a response. Its events and failures follow LinkEventSubscription.
 */
#[ORM\Entity(repositoryClass: LinkMqttBrokerRepository::class)]
class LinkMqttBroker
{
    use LinkEventSubscription;

    /**
     * Port of MQTT over TLS, used when the URL gives none.
     */
    public const int DEFAULT_PORT = 8883;

    /**
     * A topic with no wildcard (`+`, `#`), not starting with `$`, which brokers keep for themselves.
     */
    private const string TOPIC_PATTERN = '/^[^$+#\x00][^+#\x00]*$/';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\Column(type: Types::STRING, length: 2048)]
    #[Assert\Url(protocols: ['mqtts'], requireTld: true)]
    #[Assert\Length(max: 2048)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $url;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\Regex(pattern: self::TOPIC_PATTERN)]
    #[Assert\Length(max: 255)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $topic;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $username = null;

    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $password = null;

    /**
     * Set, never persisted, when this request created the broker or changed how to reach it:
     *  the broker is then checked before the link is saved.
     */
    public bool $isChanged = false;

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

    /**
     * Host of the broker, read from its URL.
     */
    public function getHost(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }

    /**
     * Port of the broker, read from its URL, `DEFAULT_PORT` when it gives none.
     */
    public function getPort(): int
    {
        return (int) (parse_url($this->url, PHP_URL_PORT) ?? self::DEFAULT_PORT);
    }

    /**
     * Serializes the broker for the API, without its password.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'topic' => $this->topic,
            'username' => $this->username,
            'events' => $this->events,
            'enabled' => $this->isEnabled()
        ];
    }
}
