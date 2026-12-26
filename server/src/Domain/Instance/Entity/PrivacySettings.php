<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Instance\Enum\LogMasking;

/**
 * What the administrator declares about the personal data of the instance, which the website repeats to its visitors,
 *  and how much of that data the logs hold. The API cannot check a declaration, so an instance declares nothing until
 *  its administrator does.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class PrivacySettings
{
    /**
     * Whether the data of the instance is hosted in Europe.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $hostedInEurope = false;

    /**
     * Whether the instance complies with the GDPR. It holds the settings below, and some of the other groups, to their
     *  protective values (see InstanceSettings::apply()).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $gdpr = false;

    /**
     * Whether the logs of the requests hold the whole IP address of the clients, instead of an anonymized one.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $fullIpAddresses = false;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: LogMasking::class, options: ['default' => 'full'])]
    public LogMasking $logMasking = LogMasking::Full;

    /**
     * Brings the settings of the logs in line with each other: the GDPR forces the protective ones, and logs without
     *  masking hold the whole IP addresses.
     *
     * @author Claude
     */
    public function align(): void
    {
        if ($this->gdpr) {
            $this->logMasking = LogMasking::Full;
        }

        $this->fullIpAddresses = !$this->gdpr && ($this->fullIpAddresses || $this->logMasking === LogMasking::None);
    }
}
