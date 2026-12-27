<?php

declare(strict_types=1);

namespace App\Domain\Report\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Report\Enum\ReportSource;
use App\Domain\Report\Enum\ReportStatus;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Infrastructure\Validator\DeliverableEmail;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Report filed against a link by a visitor, with an optional email address to reach them, whose domain must be able to
 *  receive mail, or by the daily check of the target URLs (see ReportSource).
 * The locale of the report request picks the language of the email telling the reporter the outcome of the review.
 * Its status is indexed for the daily summary of the pending reports and the report command.
 *
 * @author Florian Trayon
 */
#[ORM\Entity]
#[ORM\Index(name: 'report_status_idx', fields: ['status'])]
class Report
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\Type(type: Link::class)]
    public Link $link;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: ReportSource::class, options: ['default' => 'visitor'])]
    public ReportSource $source = ReportSource::Visitor;

    /**
     * Target URL of the link when it was reported, null for a report older than this field. The owner may change the
     *  URL before the review, so the administrator reads the reported one. Once a report of the daily check is
     *  rejected, the check leaves the link alone only while it keeps that URL (see LinkThreatScan).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 2048, nullable: true)]
    public ?string $suspectedUrl = null;

    #[ORM\Column(type: Types::STRING, length: 500)]
    #[Assert\Length(min: 10, max: 500)]
    #[Assert\Regex(pattern: '/\x00/', match: false)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $reason;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(min: 10, max: 100)]
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\NoSuspiciousCharacters]
    #[DeliverableEmail]
    public ?string $email = null;

    #[ORM\Column(type: Types::STRING, length: 2, options: ['default' => 'en'])]
    public string $locale = 'en';

    #[ORM\Column(type: Types::STRING, length: 10, enumType: ReportStatus::class, options: ['default' => 'pending'])]
    public ReportStatus $status = ReportStatus::Pending;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    /**
     * Generates the identifier and stamps the creation date.
     *
     * @author Florian Trayon
     */
    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
    }
}
