<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Restriction of the API to the allowed origins and the local network, which must send the private API key in the
 *  `X-RVN-Api-Key` header when one is set. An access key granting `private_api` declares its own origins on top.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class PrivateApiSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    /**
     * Browser origins allowed to call a private API: URLs, `*` for every origin, or none for the local network and
     *  the origins of the access keys only.
     *
     * @var string[]
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    #[Assert\Count(max: 50)]
    #[Assert\All([
        new Assert\NotBlank(),
        new Assert\Length(max: 255),
        new Assert\AtLeastOneOf([new Assert\EqualTo('*'), new Assert\Url(requireTld: false)])
    ])]
    public array $allowedOrigins = [];

    /**
     * Key the allowed origins send, null to check the origin only, since a browser cannot keep a key secret.
     *  In a request body, null or a missing field keeps the current key and an empty string removes it. A key set
     *  holds 32 characters or more, as the API compares it with what any caller sends and a short one is guessed.
     *
     * @author Claude
     */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Assert\When(expression: 'value !== ""', constraints: [new Assert\Length(min: 32)])]
    public ?string $key = null;
}
