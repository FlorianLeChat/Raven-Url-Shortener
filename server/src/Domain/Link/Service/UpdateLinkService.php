<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use Exception;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\AccessKeyTrust;
use App\Domain\Shared\ExpirationDate;
use App\Domain\Link\Factory\LinkFactory;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\ValueObject\OptionsInput;
use App\Domain\Link\Factory\LinkWebhookFactory;
use App\Domain\Link\Factory\LinkMqttBrokerFactory;

/**
 * Updates a shortened link on behalf of its owner, then sends `link.updated` with the fields that changed,
 *  and `link.trusted` when the link becomes trusted.
 * An access key granting `trusted_links` keeps the link trusted whatever its new URL.
 * The administrator skips the checks of a new target URL and of new destinations, as when creating a link, and
 *  goes through the features closed for the instance (see InstanceSettings).
 *
 * @author Florian Trayon
 */
final readonly class UpdateLinkService
{
    /**
     * Fields of a patch, named as in `link.updated`.
     */
    private const array PATCH_FIELDS = [
        'url' => 'url',
        'slug' => 'slug',
        'password' => 'options.password',
        'expiresAt' => 'options.expiresAt',
        'maxVisits' => 'options.maxVisits',
        'reminderEmail' => 'options.reminder'
    ];

    public function __construct(
        private LinkFactory $factory,
        private LinkRepository $repository,
        private LinkAccessGuard $accessGuard,
        private SlugAvailability $slugAvailability,
        private LinkCheck $linkCheck,
        private DestinationCheck $destinationCheck,
        private LinkEventPublisher $publisher,
        private ReminderEmailSetting $reminderEmail
    ) {
    }

    /**
     * Reads the fields an update can change, named as in the serialized link: `url`, `options.maxVisits`...
     *  The webhook is compared without its secret, which only a new URL or format changes, and the broker without
     *  its password. The password of the link is left to the caller: its hash differs at each update,
     *  so only the request tells whether it changed.
     *
     * @return array<string, mixed>
     */
    private static function getUpdatableFields(Link $link): array
    {
        $webhook = $link->apiKey?->webhook;
        $broker = $link->apiKey?->mqttBroker;

        return [
            'url' => $link->url,
            'slug' => $link->slug,
            'trusted' => $link->trust->granted,
            'options.expiresAt' => $link->expiresAt,
            'options.maxVisits' => $link->maxVisits,
            'options.maxVisitsAction' => $link->maxVisitsAction,
            'options.apiManagement' => $link->apiKey !== null,
            'options.reminder' => $link->apiKey?->reminderEmail,
            'options.webhook' => $webhook !== null ? [$webhook->url, $webhook->format, $webhook->events] : null,
            'options.mqtt' => $broker !== null
                ? [$broker->url, $broker->topic, $broker->username, $broker->events]
                : null
        ];
    }

    /**
     * Lists the fields whose value differs. Dates are compared by value.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return string[]
     */
    private static function getChangedFields(array $before, array $after): array
    {
        return array_keys(array_filter($after, static fn (mixed $value, string $name): bool
            => $value != $before[$name], ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Queues `link.updated` with the changed fields, and `link.trusted` when the update made the link trusted.
     *
     * @param string[] $fields
     */
    private function notifyUpdate(Link $link, array $fields, bool $wasTrusted): void
    {
        $this->publisher->notify(LinkEvent::Updated, $link, ['fields' => array_values(array_unique($fields))]);

        if (!$wasTrusted && $link->trust->granted) {
            $this->publisher->notify(LinkEvent::Trusted, $link);
        }
    }

    /**
     * Updates the single field named by `field` once the API key is checked. A date, a number or a password
     *  is checked before the link is built with it (see ExpirationDate, LinkOptions), and the target URL
     *  only when it changes: the stored one was checked when it was set. An empty password removes it.
     * `reminderEmail` sets the reminder address of the API key, for all its links, in the language of the caller. The
     *  address gets its confirmation email once the link is saved; an empty value removes it (see
     *  ReminderEmailSetting).
     * A disabled or reported link, or one waiting for the review of its trust request, cannot be updated.
     * @throws Exception
     *
     * @author Florian Trayon
     */
    public function patchLink(Caller $caller, Link $link, string $field, string $value): Link
    {
        $this->accessGuard->checkEditing($caller, $link);
        $this->linkCheck->ensureChangeLeft($caller);

        $value = trim($value);
        $wasTrusted = $link->trust->granted;
        $previousUrl = $link->url;

        if ($field === 'slug') {
            $this->slugAvailability->ensureAllowed($caller, $value);
        }

        if ($field === 'expiresAt') {
            $this->linkCheck->checkExpiration($caller, ExpirationDate::parse($value));
        }

        if ($field === 'maxVisits') {
            LinkOptions::parseMaxVisits($value);
        }

        if ($field === 'password' && $value !== '') {
            LinkOptions::checkPassword($value);
        }

        $reminderToken = null;

        if ($field === 'reminderEmail') {
            $reminderToken = $this->reminderEmail->patch($link, $value, $caller->locale);
        } else {
            $this->factory->patch($link, $field, $value);
        }

        AccessKeyTrust::apply($caller, $link);

        $finalUrl = $this->linkCheck->check($caller, $link, $previousUrl);

        if ($link->url !== $previousUrl) {
            $this->factory->confirmDomainTrust($link, $finalUrl);
        }

        $this->linkCheck->countChange($caller, $link, $previousUrl, $finalUrl);

        $this->repository->save($link);
        $this->reminderEmail->queueConfirmation($link, $reminderToken);
        $this->notifyUpdate($link, [self::PATCH_FIELDS[$field]], $wasTrusted);

        return $link;
    }

    /**
     * Replaces the values of the link once the API key is checked, keeping the current value of every field
     *  and option left out (see LinkOptions).
     * `options.apiManagement` set to false takes the link off its API key, deleted with its webhook and its MQTT broker
     *  when it manages no other link: the link can then no longer be managed, for good. A new password is reported as
     *  changed even when it matches the former one.
     * The target URL is checked only when it changes, and the link keeps its trust until then. A disabled or reported
     *  link, or one waiting for the review of its trust request, cannot be updated.
     * @throws Exception
     *
     * @author Florian Trayon
     */
    public function replaceLink(Caller $caller, Link $link, ?string $url, ?string $slug, OptionsInput $optionsInput): Link
    {
        $this->accessGuard->checkEditing($caller, $link);
        $this->linkCheck->ensureChangeLeft($caller);

        $before = self::getUpdatableFields($link);
        $previousUrl = $link->url;

        $url ??= $link->url;
        $slug ??= $link->slug;
        $options = LinkOptions::fromInput($optionsInput, $link);

        if ($options->expiresAt != $link->expiresAt) {
            $this->linkCheck->checkExpiration($caller, $options->expiresAt);
        }

        if ($link->slug !== $slug) {
            $this->slugAvailability->ensureAllowed($caller, $slug);
        }

        $this->factory->update($link, $url, $slug, $options);
        AccessKeyTrust::apply($caller, $link);
        LinkWebhookFactory::apply($link, $options, $caller->locale);
        LinkMqttBrokerFactory::apply($link, $options->mqtt);
        $reminderToken = $this->reminderEmail->apply($link, $options->reminderEmail, $caller->locale);

        $finalUrl = $this->linkCheck->check($caller, $link, $previousUrl);

        if ($link->url !== $previousUrl) {
            $this->factory->confirmDomainTrust($link, $finalUrl);
        }

        $this->factory->applyPassword($link, $options->password);
        $this->destinationCheck->check($caller, $link, $options);
        $this->linkCheck->countChange($caller, $link, $previousUrl, $finalUrl);

        if ($options->apiManagement) {
            $this->repository->save($link);
        } else {
            $this->repository->releaseApiKey($link);
        }

        $this->reminderEmail->queueConfirmation($link, $reminderToken);

        $fields = self::getChangedFields($before, self::getUpdatableFields($link));

        if ($options->password !== null) {
            $fields[] = 'options.password';
        }

        if ($options->mqtt->password !== null) {
            $fields[] = 'options.mqtt';
        }

        $this->notifyUpdate($link, $fields, $before['trusted'] === true);

        return $link;
    }
}
