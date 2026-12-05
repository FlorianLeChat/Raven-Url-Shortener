<?php

declare(strict_types=1);

namespace App\Domain\Service;

use Exception;
use App\Domain\Entity\Link;
use Random\RandomException;
use App\Domain\Enum\LinkEvent;
use App\Domain\Factory\LinkFactory;
use App\Domain\ValueObject\LinkOptions;
use Doctrine\ORM\Exception\ORMException;
use App\Action\Request\PatchLinkRequest;
use App\Action\Request\ReplaceLinkRequest;
use App\Domain\Factory\LinkWebhookFactory;
use App\Domain\Factory\LinkMqttBrokerFactory;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Validator\ExpirationDate;
use App\Domain\Service\Abstract\BaseLinkService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Updates a shortened link on behalf of its owner, then sends `link.updated` with the fields that changed,
 *  and `link.trusted` when the link becomes trusted.
 * An access key granting `trusted_links` keeps the link trusted whatever its new URL.
 */
final class UpdateLinkService extends BaseLinkService
{
    /**
     * Fields of a patch, named as in `link.updated`.
     */
    private const array PATCH_FIELDS = [
        'url' => 'url',
        'slug' => 'slug',
        'password' => 'options.password',
        'expiresAt' => 'options.expiresAt',
        'maxVisits' => 'options.maxVisits'
    ];

    /**
     * Reads the fields an update can change, named as in the serialized link: `url`, `options.maxVisits`...
     *  The webhook is compared without its secret, which only a new URL changes, and the broker without its
     *  password. The password of the link is left to the caller: its hash differs at each update,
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
            'trusted' => $link->trusted,
            'options.expiresAt' => $link->expiresAt,
            'options.maxVisits' => $link->maxVisits,
            'options.maxVisitsAction' => $link->maxVisitsAction,
            'options.apiManagement' => $link->apiKey !== null,
            'options.webhook' => $webhook !== null ? ['url' => $webhook->url, 'events' => $webhook->events] : null,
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
        $this->notifier->notify(LinkEvent::Updated, $link, ['fields' => array_values(array_unique($fields))]);

        if (!$wasTrusted && $link->trusted) {
            $this->notifier->notify(LinkEvent::Trusted, $link);
        }
    }

    /**
     * Updates the single field named by `field` once the API key is checked. A date, a number or a password
     *  is checked before the link is built with it (see ExpirationDate, LinkOptions), and the target URL
     *  only when it changes: the stored one was checked when it was set. An empty password removes it.
     * A disabled or reported link cannot be updated.
     * @throws UniqueConstraintViolationException|ORMException|Exception
     */
    public function patchLink(Request $request, Link $link, PatchLinkRequest $input): Link
    {
        $this->checkApiKey($link, $request);
        $this->checkEnabled($link);
        $this->checkForReports($link);

        $field = $input->field;
        $value = trim($input->value);
        $wasTrusted = $link->trusted;
        $previousUrl = $link->url;

        if ($field === 'slug') {
            $this->checkSlug($value);
        }

        if ($field === 'expiresAt') {
            ExpirationDate::parse($value, $this->translator);
        }

        if ($field === 'maxVisits') {
            LinkOptions::parseMaxVisits($value, $this->translator);
        }

        if ($field === 'password' && $value !== '') {
            LinkOptions::checkPassword($value, $this->translator);
        }

        LinkFactory::patch($link, $field, $value);
        $this->applyAccessKeyTrust($request, $link);

        $this->validateLink($link);

        if ($link->url !== $previousUrl) {
            $this->checkUrl($link->url);
        }

        $this->repository->save($link, true);
        $this->notifyUpdate($link, [self::PATCH_FIELDS[$field]], $wasTrusted);

        return $link;
    }

    /**
     * Replaces the values of the link once the API key is checked, keeping the current value of every field
     *  and option left out (see LinkOptions).
     * `options.apiManagement` set to false deletes the API key, the webhook and the MQTT broker: the link can then
     *  no longer be managed, for good. A new password is reported as changed even when it matches the former one.
     * The target URL is checked only when it changes. A disabled or reported link cannot be updated.
     * @throws UniqueConstraintViolationException|ORMException|RandomException
     */
    public function replaceLink(Request $request, Link $link, ReplaceLinkRequest $input): Link
    {
        $this->checkApiKey($link, $request);
        $this->checkEnabled($link);
        $this->checkForReports($link);

        $before = self::getUpdatableFields($link);

        $url = $input->url ?? $link->url;
        $slug = $input->slug ?? $link->slug;
        $options = LinkOptions::fromInput($input->options, $this->translator, $link);

        if ($link->slug !== $slug) {
            $this->checkSlug($slug);
        }

        LinkFactory::update($link, $url, $slug, $options);
        $this->applyAccessKeyTrust($request, $link);
        LinkWebhookFactory::apply($link, $options);
        LinkMqttBrokerFactory::apply($link, $options->mqtt);

        $this->validateLink($link);

        if ($link->url !== $before['url']) {
            $this->checkUrl($link->url);
        }

        $this->checkEventDestinations($link);

        $apiKey = $link->apiKey;

        if (!$options->apiManagement && $apiKey !== null) {
            $this->entityManager->remove($apiKey);
            $link->apiKey = null;
        }

        $this->repository->save($link, true);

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
