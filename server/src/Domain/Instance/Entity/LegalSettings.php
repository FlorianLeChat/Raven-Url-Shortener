<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Facts the legal documents of the website state about who runs the instance. The API only stores them and hands them
 *  to every visitor. Each one is empty until the administrator fills it in, and the website then says it is missing.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class LegalSettings
{
    /**
     * Person or company publishing the website, responsible for the personal data it handles.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 200, options: ['default' => ''])]
    #[Assert\Length(max: 200)]
    public string $publisher = '';

    /**
     * Email address the readers write to, about their personal data among others.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 254, options: ['default' => ''])]
    #[Assert\Length(max: 254)]
    #[Assert\Email]
    public string $contact = '';

    /**
     * Name and address of the company hosting the website.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 500, options: ['default' => ''])]
    #[Assert\Length(max: 500)]
    public string $host = '';

    /**
     * Country whose law governs the terms of use, as its ISO 3166-1 code of two letters. The website names it in the
     *  language of the reader.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 2, options: ['default' => ''])]
    #[Assert\Regex('/^[A-Z]{2}$/D')]
    public string $country = '';

    /**
     * City whose courts settle a dispute about the terms of use.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 100, options: ['default' => ''])]
    #[Assert\Length(max: 100)]
    public string $jurisdiction = '';
}
