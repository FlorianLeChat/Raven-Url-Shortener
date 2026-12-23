<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\UrlChecker;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Exception\UnsafeUrl;
use App\Domain\Link\Port\ShortenerAddresses;
use App\Domain\Link\Exception\UnreachableUrl;
use App\Domain\Link\Exception\SelfReferencingUrl;
use App\Domain\Link\ValueObject\ShortenerAddress;
use App\Domain\Link\Exception\TooManyThreatChecks;
use App\Domain\Link\Exception\ThreatCheckUnavailable;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Checks a new or changed link before it is saved: its entity constraints, then its target URL, which may neither
 *  lead back to the shortener, nor fail to answer, nor be suspected by Google Safe Browsing.
 * A violation of the webhook, the MQTT broker or the reminder address is reported under the option that set it,
 *  such as `webhookUrl`, as the other refusals of these options are.
 */
final readonly class LinkCheck
{
    /**
     * Option of the request setting each property of a destination or of the reminder address.
     */
    private const array DESTINATION_FIELDS = [
        'apiKey.webhook.url' => 'webhookUrl',
        'apiKey.mqttBroker.url' => 'mqttUrl',
        'apiKey.mqttBroker.topic' => 'mqttTopic',
        'apiKey.mqttBroker.username' => 'mqttUsername',
        'apiKey.mqttBroker.password' => 'mqttPassword',
        'apiKey.reminderEmail' => 'reminderEmail'
    ];

    public function __construct(
        private ValidatorInterface $validator,
        private UrlChecker $urlChecker,
        private ThreatCheck $threatCheck,
        private ShortenerAddresses $shortenerAddresses
    ) {
    }

    /**
     * Runs the constraints, then makes sure the target URL leads elsewhere than the shortener, answers and is not
     *  suspected of a threat, nor the URL it redirects to (see ThreatCheck), in that order, so a dead address uses
     *  no quota of Google.
     *  The URL of a changed link is checked only when it differs from the previous one: the stored one was checked
     *  when it was set. The shortener is ruled out before any request leaves for it.
     *  The administrator skips the last two checks: they may shorten an address the API cannot reach.
     * @param string|null $previousUrl URL of the link before the change, null for a new link.
     * @param bool $isUrlChecked Whether the target URL must answer and be safe, false for the administrator.
     * @throws ValidationFailed When at least one constraint fails, with every violation by field.
     * @throws SelfReferencingUrl When the target URL leads to the website or the API of the shortener.
     * @throws UnreachableUrl When the target URL does not answer.
     * @throws UnsafeUrl When Google Safe Browsing suspects the target URL.
     * @throws TooManyThreatChecks When the client has used its checks of the day with Google Safe Browsing.
     * @throws ThreatCheckUnavailable When the target URL could not be checked and the instance refuses it then.
     */
    public function check(Link $link, ?string $previousUrl = null, bool $isUrlChecked = true): void
    {
        ValidationFailed::throwOnViolations($this->validator->validate($link), self::DESTINATION_FIELDS);

        if ($link->url === $previousUrl) {
            return;
        }

        if ($this->isShortenerUrl($link->url)) {
            throw new SelfReferencingUrl();
        }

        if ($isUrlChecked) {
            $finalUrl = $this->urlChecker->check($link->url);
            $this->threatCheck->ensureSafe($link->url, $finalUrl);
        }
    }

    /**
     * Tells whether the URL leads to one of the addresses of the shortener.
     *
     * @author Claude
     */
    private function isShortenerUrl(string $url): bool
    {
        $covers = static fn (string $address): bool => ShortenerAddress::fromUrl($address)?->covers($url) === true;

        return array_any($this->shortenerAddresses->list(), $covers);
    }
}
