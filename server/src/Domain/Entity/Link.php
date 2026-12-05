<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Enum\MaxVisitsAction;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Infrastructure\Repository\LinkRepository;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Shortened link: the target URL, the slug it is reached by and the options chosen at its creation.
 * Its dates are indexed for the scheduled tasks: the cleanup of the expired and forgotten links
 *  and the expiration notice.
 */
#[ORM\Entity(repositoryClass: LinkRepository::class)]
#[ORM\Index(name: 'link_expires_at_idx', fields: ['expiresAt'])]
#[ORM\Index(name: 'link_visited_at_idx', fields: ['visitedAt'])]
#[ORM\Index(name: 'link_created_at_idx', fields: ['createdAt'])]
class Link
{
    /**
     * Pattern of a slug: the `Requirement::ASCII_SLUG` of the routes reaching a link, so every slug a link
     *  is saved with can be requested. A dash only joins letters and digits.
     */
    public const string SLUG_PATTERN = '/^' . Requirement::ASCII_SLUG . '$/D';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $id;

    #[ORM\Column(type: Types::STRING, length: 2048)]
    #[Assert\Url(requireTld: true)]
    #[Assert\Length(max: 2048)]
    #[Assert\NotBlank(normalizer: 'trim')]
    public string $url;

    #[ORM\Column(type: Types::STRING, length: 50, unique: true)]
    #[Assert\Regex(pattern: self::SLUG_PATTERN)]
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

    /**
     * Whether a report still waits for an administrator: the link is locked until then. Kept on the link,
     *  so reading or visiting it never queries the reports: set by ReportFactory::create(), and computed again
     *  from the reports after a review (see LinkRepository::updateReported()).
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $reported = false;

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
        $this->createdAt = new DateTimeImmutable();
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
            'reported' => $this->reported,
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
