<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * ALTCHA proof of work asked before a link is created or reported. The key signing the challenges is drawn by the
 *  API the first time the administrator turns the CAPTCHA on (see InstanceSettingsService), stored encrypted, and
 *  never sent to a client: a request body cannot set it.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class CaptchaSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    /**
     * Secret signing the challenges, null until the CAPTCHA is turned on for the first time.
     *
     * @author Claude
     */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    public ?string $hmacKey = null;
}
