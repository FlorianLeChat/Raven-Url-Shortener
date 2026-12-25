<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Deletion of the links nobody visits any more, by the daily cleanup (see OutdatedShortcutCleanup). While it is off, a
 *  link without an expiration date stays until someone deletes it.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class UnvisitedLinkSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $enabled = true;

    /**
     * Days without a visit after which a link is deleted, counted from its creation when it was never visited. Lowering
     *  it deletes more links at the next cleanup, for good.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 365])]
    #[Assert\Range(min: 30, max: 3_650)]
    public int $days = 365;
}
