<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Umami instance the website loads its analytics script from. The API only stores these settings and hands them to
 *  every visitor of the website: none of them is a secret.
 *
 * @see https://umami.is/docs/tracker-configuration
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class AnalyticsSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    /**
     * Base URL of the Umami instance serving `script.js`.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 2048, options: ['default' => ''])]
    #[Assert\Length(max: 2048)]
    #[Assert\Url(protocols: ['https', 'http'], requireTld: false)]
    #[Assert\When(expression: 'this.enabled', constraints: [new Assert\NotBlank()])]
    public string $endpoint = '';

    /**
     * Identifier of the website in Umami.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 100, options: ['default' => ''])]
    #[Assert\Length(max: 100)]
    #[Assert\When(expression: 'this.enabled', constraints: [new Assert\NotBlank()])]
    public string $projectId = '';

    /**
     * Name of the deployment told to Umami with each event.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 50, options: ['default' => ''])]
    #[Assert\Length(max: 50)]
    public string $environment = '';

    /**
     * Whether the script honours the Do Not Track and Global Privacy Control signals of the visitor.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $respectDnt = true;
}
