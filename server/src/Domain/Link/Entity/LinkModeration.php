<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * What the reports and the administrators hold against a link.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class LinkModeration
{
    /**
     * Whether the pending reports are enough to lock the link, unless it is trusted (see Link::isUnderReview()):
     *  as many as the administrator set, or a single one of the daily check of the target URLs (see ReportSettings).
     *  Kept on the link, so reading or visiting it never queries the reports: computed again from them each time one is
     *  filed or reviewed, and when these settings change (see LinkRepository::updateReported()).
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $reported = false;

    /**
     * Whether an administrator disabled the link, directly or by accepting a report: only an administrator can then
     *  enable or delete it (see Link::setEnabled()).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $disabledByAdmin = false;
}
