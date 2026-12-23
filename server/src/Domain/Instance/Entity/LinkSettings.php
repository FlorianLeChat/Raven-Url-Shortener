<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Limits every link of the instance is held to: the ports its MQTT broker may listen on, how many links may share its
 *  management key, and the check of its target URL. The request sends the first two outside any group, and the check as
 *  a group of its own (see InstanceSettingsUpdate).
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class LinkSettings
{
    /**
     * Ports a broker of a link may listen on while `mqttTlsPortsOnly` is on: 8883 of MQTT over TLS, and 443 of HTTPS,
     *  which some hosted brokers also open to MQTT over TLS.
     *
     * @author Claude
     */
    public const array BROKER_TLS_PORTS = [443, 8883];

    /**
     * Highest number of links per management key an administrator may set.
     *
     * @author Claude
     */
    public const int MAX_LINKS_PER_KEY = 10_000;

    /**
     * Whether the brokers of the links must listen on one of BROKER_TLS_PORTS. The API resolves the host of a broker
     *  again each time it connects, so on any other port a DNS answer changed in between could make it probe a
     *  service of the private network. Turning it off accepts that risk to reach brokers on other ports.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $mqttTlsPortsOnly = true;

    /**
     * Links one management key may manage at most: the cap bounds what a leaked or expired key costs. Lowering it takes
     *  no link off a key already above it, which only accepts no more.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 100])]
    public int $maxLinksPerKey = 100;

    #[ORM\Embedded(class: SafeBrowsingSettings::class)]
    public SafeBrowsingSettings $safeBrowsing;

    /**
     * Starts the check of the target URLs at its defaults. Doctrine fills it from a stored row without calling this.
     *
     * @author Claude
     */
    public function __construct()
    {
        $this->safeBrowsing = new SafeBrowsingSettings();
    }

    /**
     * Tells whether a broker of a link may listen on the port (see `mqttTlsPortsOnly`).
     *
     * @author Claude
     */
    public function allowsBrokerPort(int $port): bool
    {
        return !$this->mqttTlsPortsOnly || in_array($port, self::BROKER_TLS_PORTS, true);
    }
}
