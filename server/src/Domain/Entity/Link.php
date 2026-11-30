<?php

namespace App\Domain\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Enum\ReportStatus;
use App\Domain\Enum\MaxVisitsAction;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Collection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Doctrine\Common\Collections\ArrayCollection;
use App\Infrastructure\Repository\LinkRepository;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Shortened link: the target URL, the slug it is reached by and the options chosen at its creation.
 */
#[ORM\Entity(repositoryClass: LinkRepository::class)]
class Link
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\Url(requireTld: true)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $url;

    #[ORM\Column(type: Types::STRING, length: 50, unique: true)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9-]+$/')]
    #[Assert\Length(min: 1, max: 50)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $slug;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $password = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $enabled = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $trusted = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $visitedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    #[Assert\Range(min: 'tomorrow', max: '+1 year')]
    public ?DateTimeImmutable $expiresAt = null;

    /**
     * Visits counted against the visit limit: the visits of a link without a limit are not counted.
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    public int $visits = 0;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\Range(min: 1, max: 1000000)]
    public ?int $maxVisits = null;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: MaxVisitsAction::class, options: ['default' => 'expire'])]
    public MaxVisitsAction $maxVisitsAction = MaxVisitsAction::Expire;

    /** @var Collection<int, Report> */
    #[ORM\OneToMany(
        targetEntity: Report::class,
        mappedBy: "link",
        cascade: ["persist", "remove"],
        fetch: "EXTRA_LAZY",
        orphanRemoval: true
    )]
    private Collection $reports;

    #[ORM\OneToOne(
        targetEntity: LinkApiKey::class,
        mappedBy: "link",
        cascade: ["persist", "remove"],
        orphanRemoval: true
    )]
    #[Assert\Valid]
    public ?LinkApiKey $apiKey = null;

    /**
     * Stamps the creation date and generates the identifier, unless given one: the fixtures need fixed identifiers.
     */
    public function __construct(?Uuid $id = null)
    {
        $this->id = $id ?? Uuid::v7();
        $this->reports = new ArrayCollection();
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Tells whether a report still waits for an administrator: the link is locked until then.
     * The collection is extra lazy: counting the matching reports runs a `COUNT` query instead of loading them.
     */
    public function hasPendingReports(): bool
    {
        $isPending = Criteria::expr()->eq('status', ReportStatus::Pending);
        $pendingCriteria = new Criteria($isPending, accessRawFieldValues: true);

        return count($this->reports->matching($pendingCriteria)) > 0;
    }

    /**
     * Tells whether the link has run out of visits.
     */
    public function hasReachedMaxVisits(): bool
    {
        return $this->maxVisits !== null && $this->visits >= $this->maxVisits;
    }

    /**
     * Serializes the link for the API, its options grouped as in the request body creating it.
     * The API key appears only in the response creating the link, the one request that knows its clear value,
     *  and the webhook secret only in the response of the request that generated it.
     *  The password of the MQTT broker never appears.
     *
     * @return array{
     *     id: Uuid,
     *     url: string,
     *     slug: string,
     *     enabled: bool,
     *     trusted: bool,
     *     reported: bool,
     *     options: array<string, mixed>,
     *     createdAt: DateTimeImmutable,
     *     updatedAt: DateTimeImmutable|null,
     *     visitedAt: DateTimeImmutable|null
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'slug' => $this->slug,
            'enabled' => $this->enabled,
            'trusted' => $this->trusted,
            'reported' => $this->hasPendingReports(),
            'options' => [
                'passwordProtected' => $this->password !== null,
                'expiresAt' => $this->expiresAt,
                'visits' => $this->visits,
                'maxVisits' => $this->maxVisits,
                'maxVisitsAction' => $this->maxVisitsAction->value,
                'apiKey' => $this->apiKey?->plainKey,
                'webhook' => $this->apiKey?->webhook?->toArray(),
                'mqtt' => $this->apiKey?->mqttBroker?->toArray()
            ],
            'createdAt' => $this->createdAt,
            'updatedAt' => $this->updatedAt,
            'visitedAt' => $this->visitedAt
        ];
    }
}
