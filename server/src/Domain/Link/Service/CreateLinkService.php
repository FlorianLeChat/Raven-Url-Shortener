<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\AccessKeyTrust;
use App\Domain\Shared\DomainException;
use App\Domain\Link\Factory\LinkFactory;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\ValueObject\OptionsInput;
use App\Domain\Link\Factory\LinkWebhookFactory;
use App\Domain\Link\Factory\LinkMqttBrokerFactory;

/**
 * Creates a shortened link from the request body.
 *
 * @author Florian Trayon
 */
final readonly class CreateLinkService
{
    public function __construct(
        private LinkFactory $factory,
        private LinkCheck $linkCheck,
        private NewLinkCount $newLinkCount,
        private SlugAvailability $slugAvailability,
        private DestinationCheck $destinationCheck,
        private SlugGenerator $slugGenerator,
        private ReminderEmailSetting $reminderEmail,
        private LinkCreationAccess $creationAccess,
        private ManagementKeys $managementKeys
    ) {
    }

    /**
     * Creates, validates and saves the link with the `options` of the request body (see LinkOptions),
     *  with an API key when `options.apiManagement` is set, and a webhook or an MQTT broker when
     *  `options.webhookUrl` or `options.mqttUrl` is also given. An `options.reminderEmail` is set in the language
     *  of the caller and gets its confirmation email once the link is saved (see ReminderEmailSetting).
     * A caller presenting an existing management key puts the link on it, whatever `options.apiManagement`: no key is
     *  issued, and a webhook, an MQTT broker or a reminder address given then changes the one of that key, for all its
     *  links. The key grants nothing else: the CAPTCHA and the rate limit still apply.
     * The slug is random when none is given. An access key granting `trusted_links` marks the link as trusted, and so
     *  does a target URL on a trusted domain, unless it redirects outside those domains.
     * The creation of links, their expiration, the webhooks and the MQTT brokers may be closed for the instance (see
     *  InstanceSettings).
     *  The administrator goes through them, and skips the checks of the target URL and of the destinations, which
     *  would refuse an address the API cannot reach.
     * Each client creates a limited number of links a day (see LinkCreationAccess), the administrator as many as they
     *  want. A site receives a limited number of new links a day too, from all clients (see SiteLinkCap). A refused
     *  link is not counted. The password is hashed once the target URL and the slug are accepted: the hash is slow on
     *  purpose.
     * @param OptionsInput $optionsInput The `options` object of the request body.
     * @throws DomainException When the caller may not create a link (see LinkCreationAccess), or when the management
     *  key presented is refused or at the cap (see ManagementKeys).
     * @throws RandomException
     *
     * @author Florian Trayon
     */
    public function createLink(Caller $caller, string $url, ?string $slug, OptionsInput $optionsInput): Link
    {
        $this->creationAccess->check($caller);

        $sharedKey = $this->managementKeys->findPresented($caller);

        if ($sharedKey !== null) {
            $this->managementKeys->ensureCapacity($sharedKey);
            $optionsInput = $optionsInput->with('apiManagement', true);
        }

        $isCustomSlug = $slug !== null;
        $slug ??= $this->slugGenerator->generate();
        $options = LinkOptions::fromInput($optionsInput);
        $this->linkCheck->checkExpiration($caller, $options->expiresAt);

        $link = $this->factory->create($url, $slug, $options);

        AccessKeyTrust::apply($caller, $link);

        if ($options->apiManagement) {
            $link->apiKey = $sharedKey ?? $this->managementKeys->issue();
        }

        LinkWebhookFactory::apply($link, $options, $caller->locale);
        LinkMqttBrokerFactory::apply($link, $options->mqtt);
        $reminderToken = $this->reminderEmail->apply($link, $options->reminderEmail, $caller->locale);

        $finalUrl = $this->linkCheck->check($caller, $link);
        $this->factory->confirmDomainTrust($link, $finalUrl);

        if ($isCustomSlug) {
            $this->slugAvailability->ensureAllowed($caller, $link->slug);
        } else {
            $this->slugAvailability->ensureAvailable($link->slug);
        }

        $this->factory->applyPassword($link, $options->password);
        $this->destinationCheck->check($caller, $link, $options);
        $this->newLinkCount->consume($caller, $link, $finalUrl);

        $this->managementKeys->saveNewLink($link, $sharedKey);
        $this->reminderEmail->queueConfirmation($link, $reminderToken);

        return $link;
    }
}
