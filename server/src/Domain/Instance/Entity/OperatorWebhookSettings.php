<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Enum\WebhookFormat;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Webhook of the administrator, receiving the events of every link, such as a Node-RED "http in" node. Unlike the
 *  webhook of a link, it may sit on the private network.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class OperatorWebhookSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    #[ORM\Column(type: Types::STRING, length: 2048, options: ['default' => ''])]
    #[Assert\Length(max: 2048)]
    #[Assert\Url(requireTld: false)]
    #[Assert\When(expression: 'this.enabled', constraints: [new Assert\NotBlank()])]
    public string $url = '';

    /**
     * Body the endpoint expects: the event of Raven, or a message of the service it belongs to.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 16, enumType: WebhookFormat::class, options: ['default' => 'generic'])]
    public WebhookFormat $format = WebhookFormat::Generic;

    /**
     * Secret signing the requests in the `X-RVN-Signature` header, null to send them unsigned. Only the
     *  generic format is signed. In a request body, null or a missing field keeps the current secret and an empty
     *  string removes it.
     *
     * @author Claude
     */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $secret = null;

    /**
     * Events the webhook receives, none for every event.
     *
     * @var string[]
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    #[Assert\All([new Assert\Choice(callback: [LinkEvent::class, 'values'])])]
    public array $events = [];

    /**
     * Tells whether the webhook receives events: enabled, with a URL.
     *
     * @author Claude
     */
    public function isActive(): bool
    {
        return $this->enabled && $this->url !== '';
    }
}
