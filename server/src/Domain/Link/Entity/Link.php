<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Link\Enum\MaxVisitsAction;
use App\Domain\Instance\Entity\LinkSettings;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Shortened link: the target URL, the slug it is reached by and the options chosen at its creation.
 * Its expiration date is indexed for the scheduled tasks (the cleanup of the expired links and the expiration notice),
 *  and its creation date for the search of the administrator. The date of the last visit has no index: no query could
 *  use it, and each visit would update it.
 *
 * @author Florian Trayon
 */
#[ORM\Entity]
#[ORM\Index(name: 'link_expires_at_idx', fields: ['expiresAt'])]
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

    #[ORM\Embedded(class: LinkTrust::class, columnPrefix: false)]
    public private(set) LinkTrust $trust;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $visitedAt = null;

    /**
     * The creators are held to the nearer limit the administrator sets (see
     *  InstanceSettingsService::ensureExpiration()).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    #[Assert\Range(min: 'tomorrow', max: '+' . LinkSettings::MAX_EXPIRATION_DAYS . ' days')]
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

    #[ORM\Embedded(class: LinkModeration::class, columnPrefix: false)]
    public private(set) LinkModeration $moderation;

    /**
     * Key managing the link, which other links may share: deleting the link leaves the key to them, and
     *  ApiKeyRepository::removeEmptied() deletes a key left without any.
     *
     * @author Claude
     */
    #[ORM\ManyToOne(targetEntity: LinkApiKey::class, inversedBy: 'links', cascade: ["persist"])]
    #[ORM\JoinColumn(nullable: true)]
    #[Assert\Valid]
    public ?LinkApiKey $apiKey = null;

    /**
     * Stamps the creation date and generates the identifier, unless given one: the fixtures need fixed identifiers.
     *
     * @author Florian Trayon
     */
    public function __construct(?Uuid $id = null)
    {
        $this->id = $id ?? Uuid::v7();
        $this->trust = new LinkTrust();
        $this->moderation = new LinkModeration();
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Enables or disables the link. An administrator who disables a link its owner already disabled takes it over: the
     *  owner can no longer enable it.
     *
     * @return bool Whether anything changed.
     *
     * @author Claude
     */
    public function setEnabled(bool $enabled, bool $isAdmin): bool
    {
        $isLocked = !$enabled && ($isAdmin || $this->moderation->disabledByAdmin);
        $isChanged = $this->enabled !== $enabled || $this->moderation->disabledByAdmin !== $isLocked;

        $this->enabled = $enabled;
        $this->moderation->disabledByAdmin = $isLocked;

        return $isChanged;
    }

    /**
     * Tells whether the link has run out of visits.
     */
    public function hasReachedMaxVisits(): bool
    {
        return $this->maxVisits !== null && $this->visits >= $this->maxVisits;
    }

    /**
     * Tells whether the reports lock the link until their review. Those of a trusted link wait for their review too, but
     *  lock nothing: anyone can file one, and an administrator, a trusted domain or an access key vouched for the link.
     *  The lock follows the trust, so a link that loses it with enough reports waiting is locked at once.
     *
     * @author Claude
     */
    public function isUnderReview(): bool
    {
        return $this->moderation->reported && !$this->trust->granted;
    }
}
