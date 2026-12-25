<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Slug a link gave up, deleted or given another one: no link takes it again, so the short links already shared never
 *  lead to the address of someone else. Only its hash is kept, since a slug may hold personal data.
 *
 * @author Claude
 */
#[ORM\Entity]
class RetiredSlug
{
    private const string HASH_ALGORITHM = 'sha256';

    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 64)]
    public private(set) string $slugHash;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) DateTimeImmutable $retiredAt;

    public function __construct(string $slug)
    {
        $this->slugHash = self::hash($slug);
        $this->retiredAt = new DateTimeImmutable();
    }

    /**
     * Hashes a slug as it is stored. Its case counts, as in the slugs of the links.
     *
     * @author Claude
     */
    public static function hash(string $slug): string
    {
        return hash(self::HASH_ALGORITHM, $slug);
    }
}
