<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Rules of the requests asking the administrator to trust a link: how often a link can send one, and how long a
 *  reviewed one is kept.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class TrustRequestSettings
{
    /**
     * Longest time an instance under the GDPR keeps a reviewed request, in days.
     *
     * @author Claude
     */
    private const int GDPR_RETENTION_DAYS = 365;

    /**
     * Days a link waits between two requests, counted from the previous one, whatever its outcome (see
     *  RequestTrustService). The previous one must still be stored to be counted, so the delay never exceeds the
     *  retention.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 30])]
    #[Assert\Range(min: 1, max: 365)]
    #[Assert\LessThanOrEqual(propertyPath: 'retentionDays')]
    public int $delayDays = 30;

    /**
     * Days a reviewed request is kept after its review (see TrustRequestCleanup).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 365])]
    #[Assert\Range(min: 30, max: 3_650)]
    public int $retentionDays = 365;

    /**
     * Brings the retention back to the longest one the GDPR allows here, a shorter one being kept.
     *
     * @author Claude
     */
    public function limitRetention(): void
    {
        $this->retentionDays = min($this->retentionDays, self::GDPR_RETENTION_DAYS);
    }
}
