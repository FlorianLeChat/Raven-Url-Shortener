<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Request the API sends to a target URL before a link takes it (see LinkCheck): whether it is sent, the statuses that
 *  let the URL pass and the redirections followed.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class TargetCheckSettings
{
    /**
     * A status from 200 to 599, or a range of them: `404`, `200-299`.
     *
     * @author Claude
     */
    private const string STATUSES_PATTERN = '/^[2-5]\d{2}(-[2-5]\d{2})?$/D';

    /**
     * Highest number of statuses and ranges an administrator may list.
     *
     * @author Claude
     */
    private const int MAX_STATUSES = 50;

    /**
     * Highest number of redirections an administrator may allow: each one is another request leaving the server.
     *
     * @author Claude
     */
    private const int MAX_REDIRECTS = 5;

    /**
     * Whether the API requests the target URL. Off, a dead address is accepted, and Google Safe Browsing never learns
     *  where the URL redirects.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $enabled = true;

    /**
     * Statuses that let the URL pass, each one alone or as a range (see STATUSES_PATTERN). Only a success by default:
     *  any site could answer 403 to the check to get its page in.
     *
     * @var string[]
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\Count(min: 1, max: self::MAX_STATUSES)]
    #[Assert\All([
        new Assert\Sequentially([
            new Assert\NotBlank(),
            new Assert\Type('string'),
            new Assert\Regex(pattern: self::STATUSES_PATTERN)
        ])
    ])]
    public array $acceptedStatuses = ['200-299'];

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    #[Assert\Range(min: 0, max: self::MAX_REDIRECTS)]
    public int $maxRedirects = 1;

    /**
     * Tells whether the status lets the URL pass. The bounds of a range may come in any order.
     *
     * @author Claude
     */
    public function accepts(int $statusCode): bool
    {
        return array_any($this->acceptedStatuses, static function (string $statuses) use ($statusCode): bool {
            $bounds = array_map(intval(...), explode('-', $statuses));

            return $statusCode >= min($bounds) && $statusCode <= max($bounds);
        });
    }
}
