<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Link\Enum\TrustSource;

/**
 * Trust of a link, which skips the warning page while it is granted, and who vouched for it.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class LinkTrust
{
    #[ORM\Column(name: 'trusted', type: Types::BOOLEAN, options: ['default' => false])]
    public private(set) bool $granted = false;

    /**
     * Null when the link is not trusted, or was trusted before the source was kept.
     *
     * @author Claude
     */
    #[ORM\Column(name: 'trusted_by', type: Types::STRING, length: 20, nullable: true, enumType: TrustSource::class)]
    public private(set) ?TrustSource $source = null;

    /**
     * Grants the trust, replacing the former source.
     *
     * @author Claude
     */
    public function grant(TrustSource $source): void
    {
        $this->granted = true;
        $this->source = $source;
    }

    /**
     * Withdraws the trust: the warning page shows again.
     *
     * @author Claude
     */
    public function withdraw(): void
    {
        $this->granted = false;
        $this->source = null;
    }
}
