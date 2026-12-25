<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * ALTCHA proof of work asked before a link is created or reported. The key signing the challenges is drawn by the
 *  API the first time the settings are saved with the CAPTCHA on (see InstanceSettings::apply()), stored encrypted, and
 *  never sent to a client: a request body cannot set it.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class CaptchaSettings
{
    /**
     * Whether the administrator wants the CAPTCHA, as on a new instance. It runs once its key is drawn (see isActive()).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $enabled = true;

    /**
     * Secret signing the challenges, null until the settings are first saved with the CAPTCHA on.
     *
     * @author Claude
     */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    public ?string $hmacKey = null;

    /**
     * Tells whether the write requests need a solved challenge: the CAPTCHA is on and its key drawn. An instance whose
     *  settings were never saved holds no key, and anyone could sign a challenge with an empty one.
     *
     * @author Claude
     */
    public function isActive(): bool
    {
        return $this->enabled && $this->hmacKey !== null;
    }
}
