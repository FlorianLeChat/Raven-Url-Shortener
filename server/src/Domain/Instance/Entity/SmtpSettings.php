<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Mail server sending the outcome of the reports, the reminder emails, the daily summaries and the error alerts.
 *  The username is also the sender address, and the address receiving the summaries and the alerts.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class SmtpSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    #[ORM\Column(type: Types::STRING, length: 255, options: ['default' => ''])]
    #[Assert\Length(max: 255)]
    #[Assert\Hostname(requireTld: false)]
    #[Assert\When(expression: 'this.enabled', constraints: [new Assert\NotBlank()])]
    public string $host = '';

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 587])]
    #[Assert\Range(min: 1, max: 65535)]
    public int $port = 587;

    /**
     * Whether the connection is encrypted from its first byte (implicit TLS, usually on port 465) rather than upgraded
     *  with STARTTLS when the server offers it. Symfony Mailer opens port 465 in TLS either way.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $implicitTls = false;

    #[ORM\Column(type: Types::STRING, length: 255, options: ['default' => ''])]
    #[Assert\Length(max: 255)]
    #[Assert\Email]
    #[Assert\When(expression: 'this.enabled', constraints: [new Assert\NotBlank()])]
    public string $username = '';

    /**
     * Password of the account, null for none. In a request body, null or a missing field keeps the current password
     *  and an empty string removes it.
     *
     * @author Claude
     */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $password = null;

    /**
     * Tells whether emails can be sent: SMTP is enabled, with a server and a sender.
     *
     * @author Claude
     */
    public function canSend(): bool
    {
        return $this->enabled && $this->host !== '' && $this->username !== '';
    }
}
