<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Rules of the reports: how many a client files, how many lock a link, what the owner of a reported link may do until
 *  the review, and how long a reviewed report is kept.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class ReportSettings
{
    /**
     * Highest number of reports an administrator may set, for a link or for a client.
     *
     * @author Claude
     */
    private const int MAX_REPORTS = 1_000;

    /**
     * Longest time an instance under the GDPR keeps the email address of a reporter after the review, in days.
     *
     * @author Claude
     */
    private const int GDPR_EMAIL_DAYS = 30;

    /**
     * Longest time an instance under the GDPR keeps a reviewed report, in days.
     *
     * @author Claude
     */
    private const int GDPR_RETENTION_DAYS = 365;

    /**
     * Days before a client can report the same link again. A client already waiting keeps the delay it was given.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 30])]
    #[Assert\Range(min: 1, max: 365)]
    public int $clientDays = 30;

    /**
     * Links a client can report in a day.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 10])]
    #[Assert\Range(min: 1, max: self::MAX_REPORTS)]
    public int $perClientDaily = 10;

    /**
     * Pending reports it takes to lock a link that is not trusted, which then takes no more. Each comes from another
     *  client (see ReportLimiter): at 1, a single visitor can take any link offline.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 3])]
    #[Assert\Range(min: 1, max: self::MAX_REPORTS)]
    public int $lockingReports = 3;

    /**
     * Pending reports a trusted link can have: they do not lock it, so a few false ones must not silence the others.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 10])]
    #[Assert\Range(min: 1, max: self::MAX_REPORTS)]
    public int $trustedMax = 10;

    /**
     * Whether a single report of the daily Google Safe Browsing check locks a link. Off, it counts as any other report.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $lockOnThreat = true;

    /**
     * Whether the owner of a link, a trusted one included, can neither change it nor act on it while a report waits for
     *  its review (see LinkAccessGuard). Off, they can until the reports lock it, and deleting the link deletes its
     *  reports.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $freezeLinks = true;

    /**
     * Days the email address of a reporter is kept after the review (see ReportCleanup). The outcome email and its
     *  retries take less than a minute, and a failed one sent again later finds no address once it is erased. Raising
     *  it also applies to the addresses already given, whose owners agreed to the previous delay.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 30])]
    #[Assert\Range(min: 1, max: 365)]
    #[Assert\LessThanOrEqual(propertyPath: 'retentionDays')]
    public int $emailDays = 30;

    /**
     * Days a reviewed report is kept after its review. The Google Safe Browsing check relies on it for 30 days after a
     *  rejection (see LinkThreatScan), hence the minimum.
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
        $this->emailDays = min($this->emailDays, self::GDPR_EMAIL_DAYS);
        $this->retentionDays = min($this->retentionDays, self::GDPR_RETENTION_DAYS);
    }
}
