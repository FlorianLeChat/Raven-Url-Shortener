<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Enum\ReportStatus;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Infrastructure\Validator\DeliverableEmail;
use App\Infrastructure\Repository\ReportRepository;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Report filed by a visitor against a link, with an optional email address to reach them,
 *  whose domain must be able to receive mail.
 * The locale of the report request picks the language of the email telling the reporter the outcome of the review.
 * Its status is indexed for the daily summary of the pending reports and the report command.
 */
#[ORM\Entity(repositoryClass: ReportRepository::class)]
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

    #[ORM\Column(type: Types::STRING, length: 500)]
    #[Assert\Length(min: 10, max: 500)]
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
     */
    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Serializes the report with the reported link.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'link' => $this->link->toArray(),
            'reason' => $this->reason,
            'email' => $this->email,
            'status' => $this->status->value,
            'reviewedAt' => $this->reviewedAt,
            'createdAt' => $this->createdAt,
            'updatedAt' => $this->updatedAt
        ];
    }
}
