<?php

declare(strict_types=1);

namespace App\Domain\Trust\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Domain\Trust\Enum\TrustRequestStatus;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Request of a link owner asking the administrator to mark their link as trusted, so it skips the warning page,
 *  with the reason the owner gives. One request of a link waits at a time; once reviewed, it is kept for the time
 *  the administrator sets (see TrustRequestCleanup). Its status is indexed for the daily summary and the console
 *  command.
 *
 * @author Claude
 */
#[ORM\Entity]
#[ORM\Index(name: 'trust_request_status_idx', fields: ['status'])]
class TrustRequest
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Link $link;

    /**
     * Target URL of the link when its owner asked: the decision holds for this address alone.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 2048)]
    public private(set) string $requestedUrl;

    #[ORM\Column(type: Types::STRING, length: 500)]
    #[Assert\Length(min: 10, max: 500)]
    #[Assert\Regex(pattern: '/\x00/', match: false)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $reason;

    #[ORM\Column(
        type: Types::STRING,
        length: 10,
        enumType: TrustRequestStatus::class,
        options: ['default' => 'pending']
    )]
    public TrustRequestStatus $status = TrustRequestStatus::Pending;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    /**
     * Generates the identifier, stamps the creation date and keeps the target URL of a pending request on the link.
     *
     * @author Claude
     */
    public function __construct(Link $link, string $reason)
    {
        $this->id = Uuid::v7();
        $this->link = $link;
        $this->reason = trim($reason);
        $this->requestedUrl = $link->url;
        $this->createdAt = new DateTimeImmutable();
    }
}
