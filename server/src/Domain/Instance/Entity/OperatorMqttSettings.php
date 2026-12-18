<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Link\Enum\LinkEvent;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * MQTT broker of the administrator, receiving the events of every link on
 *  `<topicPrefix>/link/<id>/<event>`. Unlike the broker of a link, it may sit on the private network and be reached
 *  without TLS.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class OperatorMqttSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    #[ORM\Column(type: Types::STRING, length: 255, options: ['default' => ''])]
    #[Assert\Length(max: 255)]
    #[Assert\Hostname(requireTld: false)]
    #[Assert\When(expression: 'this.enabled', constraints: [new Assert\NotBlank()])]
    public string $host = '';

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1883])]
    #[Assert\Range(min: 1, max: 65535)]
    public int $port = 1883;

    /**
     * Username of the broker, empty to connect without credentials.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 255, options: ['default' => ''])]
    #[Assert\Length(max: 255)]
    public string $username = '';

    /**
     * Password of the broker, null for none. In a request body, null or a missing field keeps the current password
     *  and an empty string removes it.
     *
     * @author Claude
     */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $password = null;

    /**
     * Whether the connection is encrypted, usually on port 8883.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $tls = false;

    /**
     * Path of the certificate authority of the broker on the server, empty for the ones of the system.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 255, options: ['default' => ''])]
    #[Assert\Length(max: 255)]
    public string $tlsCaFile = '';

    #[ORM\Column(type: Types::STRING, length: 100, options: ['default' => 'raven'])]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[^#+]*$/', message: 'mqtt.topic_prefix_wildcard')]
    public string $topicPrefix = 'raven';

    /**
     * Quality of service of the messages: 0, 1 or 2.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    #[Assert\Range(min: 0, max: 2)]
    public int $qos = 1;

    /**
     * Whether the broker keeps the last message of each topic.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $retain = false;

    /**
     * Events published on the broker, none for every event.
     *
     * @var string[]
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    #[Assert\All([new Assert\Choice(callback: [LinkEvent::class, 'values'])])]
    public array $events = [];

    /**
     * Tells whether the broker receives events: enabled, with a host.
     *
     * @author Claude
     */
    public function isActive(): bool
    {
        return $this->enabled && $this->host !== '';
    }
}
