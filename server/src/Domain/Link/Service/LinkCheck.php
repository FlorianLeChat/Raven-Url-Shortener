<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\RateLimited;
use App\Domain\Link\Port\UrlChecker;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Exception\UnsafeUrl;
use App\Domain\Link\Port\ShortenerAddresses;
use App\Domain\Link\Exception\UnreachableUrl;
use App\Domain\Link\Port\OutboundCheckLimiter;
use App\Domain\Link\Exception\SelfReferencingUrl;
use App\Domain\Link\ValueObject\ShortenerAddress;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\Link\Exception\ThreatCheckUnavailable;
use App\Domain\Instance\Service\InstanceSettingsService;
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
        private OutboundCheckLimiter $outboundLimiter,
        private ThreatCheck $threatCheck,
        private NewLinkCount $newLinkCount,
        private ShortenerAddresses $shortenerAddresses,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Runs the constraints, then makes sure the target URL leads elsewhere than the shortener, answers and is not
     *  suspected of a threat, nor the URL it redirects to (see ThreatCheck), in that order, so a dead address uses
     *  no quota of Google.
     *  The URL of a changed link is checked only when it differs from the previous one: the stored one was checked
     *  when it was set. The shortener is ruled out before any request leaves for it.
     *  The administrator skips the last two checks: they may shorten an address the API cannot reach. An access key
     *  granting `unreachable_urls` skips the request to the target URL only, so Google never learns where it redirects.
     *  The administrator can turn that request off for everyone (see TargetCheckSettings).
     * @param string|null $previousUrl URL of the link before the change, null for a new link.
     * @return string URL the target URL redirects to, the target URL itself without a redirection or without a request.
     * @throws ValidationFailed When at least one constraint fails, with every violation by field.
     * @throws SelfReferencingUrl When the target URL leads to the website or the API of the shortener.
     * @throws RateLimited When the client has used its requests of the day to target URLs, its lookups of the day for a
     *  reminder address, or its checks of the day with Google Safe Browsing.
     * @throws UnreachableUrl When the target URL does not answer.
     * @throws UnsafeUrl When Google Safe Browsing suspects the target URL.
     * @throws ThreatCheckUnavailable When the target URL could not be checked and the instance refuses it then.
     */
    public function check(Caller $caller, Link $link, ?string $previousUrl = null): string
    {
        ValidationFailed::throwOnViolations($this->validator->validate($link), self::DESTINATION_FIELDS);

        if ($link->url === $previousUrl) {
            return $link->url;
        }

        if ($this->isShortenerUrl($link->url)) {
            throw new SelfReferencingUrl();
        }

        if ($caller->isAdmin) {
            return $link->url;
        }

        $isUnreachableAllowed = !$this->instanceSettings->getSettings()->links->targetCheck->enabled
            || $caller->hasCapability(AccessKeyCapability::UnreachableUrls);

        if (!$isUnreachableAllowed) {
            $this->outboundLimiter->consumeUrl();
        }

        $finalUrl = $isUnreachableAllowed ? $link->url : $this->urlChecker->check($link->url);

        $this->threatCheck->ensureSafe($link->url, $finalUrl);

        return $finalUrl;
    }

    /**
     * Refuses a new expiration date the administrator does not allow, before the link is built with it.
     * @throws DomainException When the expiration of the links is closed or the date too far (see
     *  InstanceSettingsService::ensureExpiration()).
     *
     * @author Claude
     */
    public function checkExpiration(Caller $caller, ?DateTimeImmutable $expiresAt): void
    {
        $this->instanceSettings->ensureExpiration($caller, $expiresAt);
    }

    /**
     * Refuses a change before any work on the link once the client has used its links of the day, such as the hash of a
     *  password or a request to the target URL.
     * @throws DomainException When the client has none left.
     *
     * @author Claude
     */
    public function ensureChangeLeft(Caller $caller): void
    {
        $this->newLinkCount->checkChange($caller);
    }

    /**
     * Counts a change against the client (see NewLinkCount), right before the link is saved so a refused one costs
     *  nothing, and a new target URL as a new link: a single link changed at will could otherwise use up the links of a
     *  site, serve one page after another, or use up every name, since a former slug is retired for good.
     * @param string $previousUrl URL of the link before the change.
     * @param string $finalUrl URL the target URL leads to (see check()).
     * @throws DomainException When the client or the site has none left.
     *
     * @author Claude
     */
    public function countChange(Caller $caller, Link $link, string $previousUrl, string $finalUrl): void
    {
        if ($link->url !== $previousUrl) {
            $this->newLinkCount->consume($caller, $link, $finalUrl);
        } else {
            $this->newLinkCount->consumeChange($caller);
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
