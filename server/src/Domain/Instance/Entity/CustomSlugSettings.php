<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Rules of the slugs the creators choose (see SlugAvailability). The administrator is exempt from the lengths, and the
 *  random slugs follow none of these rules.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class CustomSlugSettings
{
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    #[Assert\Range(min: 1, max: LinkSettings::MAX_SLUG_LENGTH)]
    #[Assert\LessThanOrEqual(propertyPath: 'maxLength')]
    public int $minLength = 1;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => LinkSettings::MAX_SLUG_LENGTH])]
    #[Assert\Range(min: 1, max: LinkSettings::MAX_SLUG_LENGTH)]
    public int $maxLength = LinkSettings::MAX_SLUG_LENGTH;

    /**
     * Whether a link may take a slug another one gave up. Off, the short links already shared never lead to the address
     *  of someone else. The slugs given up are recorded either way, so turning it off again covers them too.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $reuse = false;
}
