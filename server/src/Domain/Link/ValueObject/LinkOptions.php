<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

use DateTimeImmutable;
use App\Domain\Shared\Message;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Shared\ExpirationDate;
use App\Domain\Link\Enum\WebhookFormat;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Enum\MaxVisitsAction;

/**
 * Options a creator sets on a link, read from the `options` object of the request body (see OptionsInput):
 *  password, expiration date, visit limit, management through an API key, the address reminded before that key
 *  expires, and the webhook and the MQTT broker receiving the events of the link (see MqttBrokerOptions).
 *  A form body sends them as `options[maxVisits]`, every value as text.
 * An option left out keeps the value of the link being replaced, or stays off on a new link.
 *  An empty value turns it off.
 */
final readonly class LinkOptions
{
    /**
     * Shortest password accepted, in bytes.
     */
    public const int PASSWORD_MIN_LENGTH = 8;

    /**
     * Longest password accepted, in bytes: the length bcrypt reads.
     */
    public const int PASSWORD_MAX_LENGTH = 72;

    /**
     * Message of the `validators` domain for a value too short.
     */
    public const string TOO_SHORT_MESSAGE = 'This value is too short. It should have {{ limit }} character or more.'
        . '|This value is too short. It should have {{ limit }} characters or more.';

    /**
     * Message of the `validators` domain for a value too long.
     */
    public const string TOO_LONG_MESSAGE = 'This value is too long. It should have {{ limit }} character or less.'
        . '|This value is too long. It should have {{ limit }} characters or less.';

    /**
     * The default values describe a link with every option off.
     * @param string|null $password Plain password, empty to remove it, null to keep the current one.
     * @param string|null $webhookUrl Webhook URL, empty to remove the webhook, null to keep the current one.
     * @param LinkEvent[]|null $webhookEvents Events of the webhook, empty for all of them,
     *  null to keep the current ones.
     * @param MqttBrokerOptions $mqtt Options of the MQTT broker, all null when the request sends none.
     * @param string|null $reminderEmail Address reminded before the API key expires, empty to remove it,
     *  null to keep the current one.
     * @param WebhookFormat|null $webhookFormat Body the webhook expects, null to keep the current one.
     */
    public function __construct(
        public ?string $password = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?int $maxVisits = null,
        public MaxVisitsAction $maxVisitsAction = MaxVisitsAction::Expire,
        public bool $apiManagement = false,
        public ?string $webhookUrl = null,
        public ?array $webhookEvents = null,
        public MqttBrokerOptions $mqtt = new MqttBrokerOptions(),
        public ?string $reminderEmail = null,
        public ?WebhookFormat $webhookFormat = null
    ) {
    }

    /**
     * Makes sure a new password holds 8 to 72 bytes, since bcrypt ignores every byte after the 72nd, and no NUL
     *  character, which it refuses.
     *  Passwords set before this rule keep working. The violation leaves the password out of its `value`,
     *  so the error body does not repeat it.
     * @throws ValidationFailed When the password is too short, too long or holds a NUL character.
     */
    public static function checkPassword(string $password): void
    {
        if (str_contains($password, "\0")) {
            $message = new Message('This value is not valid.', domain: 'validators');

            throw ValidationFailed::single('password', 'REGEX_FAILED_ERROR', '', $message);
        }

        $length = strlen($password);
        $isTooShort = $length < self::PASSWORD_MIN_LENGTH;
        $isTooLong = $length > self::PASSWORD_MAX_LENGTH;

        if (!$isTooShort && !$isTooLong) {
            return;
        }

        $limit = $isTooShort ? self::PASSWORD_MIN_LENGTH : self::PASSWORD_MAX_LENGTH;
        $message = new Message(
            $isTooShort ? self::TOO_SHORT_MESSAGE : self::TOO_LONG_MESSAGE,
            ['{{ limit }}' => $limit, '%count%' => $limit],
            'validators'
        );

        throw ValidationFailed::single('password', $isTooShort ? 'TOO_SHORT_ERROR' : 'TOO_LONG_ERROR', '', $message);
    }

    /**
     * Reads a visit limit, empty for none. Its range is a constraint of the Link entity.
     * @throws ValidationFailed When the value is not an integer.
     */
    public static function parseMaxVisits(string $value): ?int
    {
        if ($value === '') {
            return null;
        }

        $maxVisits = filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);

        if ($maxVisits === null) {
            $message = new Message(
                'This value should be of type {{ type }}.',
                ['{{ type }}' => 'int'],
                'validators'
            );

            throw ValidationFailed::single('maxVisits', 'INVALID_TYPE_ERROR', $value, $message);
        }

        return $maxVisits;
    }

    /**
     * @throws ValidationFailed When the value names no MaxVisitsAction case.
     */
    private static function parseMaxVisitsAction(string $value): MaxVisitsAction
    {
        $action = MaxVisitsAction::tryFrom($value);

        if ($action === null) {
            $message = new Message('The value you selected is not a valid choice.', domain: 'validators');

            throw ValidationFailed::single('maxVisitsAction', 'NO_SUCH_CHOICE_ERROR', $value, $message);
        }

        return $action;
    }

    /**
     * Reads the events of a destination among those a link creator can pick (see LinkEvent::ownerEvents()).
     *
     * @param mixed[] $values
     * @param string $field Option the violation names: `webhookEvents` or `mqttEvents`.
     * @return LinkEvent[]
     * @throws ValidationFailed When a value names no such event.
     */
    public static function parseEvents(array $values, string $field): array
    {
        $events = [];
        $ownerEvents = LinkEvent::ownerEvents();

        foreach ($values as $value) {
            $event = is_string($value) ? LinkEvent::tryFrom($value) : null;

            if (!in_array($event, $ownerEvents, true)) {
                $message = new Message('The value you selected is not a valid choice.', domain: 'validators');
                $invalidValue = is_scalar($value) ? (string) $value : (string) json_encode($value);

                throw ValidationFailed::single($field, 'NO_SUCH_CHOICE_ERROR', $invalidValue, $message);
            }

            $events[] = $event;
        }

        return $events;
    }

    /**
     * Reads the format of a webhook, empty for the generic one.
     *
     * @return WebhookFormat|null Null when the caller left it out.
     * @throws ValidationFailed When the value names no format.
     *
     * @author Claude
     */
    private static function parseWebhookFormat(?string $value): ?WebhookFormat
    {
        if ($value === null) {
            return null;
        }

        $format = $value === '' ? WebhookFormat::Generic : WebhookFormat::tryFrom($value);

        return $format ?? throw ValidationFailed::invalidChoice('webhookFormat', $value);
    }

    /**
     * Makes sure a destination or a reminder address comes with API management: it is managed through the API key
     *  of its link.
     * @param string $field Option the violation names: `webhookUrl`, `mqttUrl` or `reminderEmail`.
     * @throws ValidationFailed When a destination URL or an address is given to a link without API management.
     */
    public static function checkManagement(
        ?string $url,
        bool $apiManagement,
        string $field
    ): void {
        $hasDestination = $url !== null && $url !== '';

        if ($hasDestination && !$apiManagement) {
            $message = new Message('api_management_required', domain: 'webhook');

            throw ValidationFailed::single($field, 'API_MANAGEMENT_REQUIRED_ERROR', $url, $message);
        }
    }

    /**
     * Reads the options of the request body, falling back on the values of `$link` when it replaces one.
     * API management stays on for a link holding an API key: only an explicit `false` deletes the key.
     * @throws ValidationFailed When an option has an invalid format.
     */
    public static function fromInput(OptionsInput $options, ?Link $link = null): self
    {
        $password = $options->getString('password');

        if ($password !== null && $password !== '') {
            self::checkPassword($password);
        }

        $expiration = $options->getString('expiresAt');
        $expiresAt = $expiration !== null ? ExpirationDate::parse($expiration) : $link?->expiresAt;

        $maxVisits = $options->getString('maxVisits');
        $maxVisits = $maxVisits !== null ? self::parseMaxVisits($maxVisits) : $link?->maxVisits;

        $action = $options->getString('maxVisitsAction');
        $currentAction = $link !== null ? $link->maxVisitsAction : MaxVisitsAction::Expire;
        $maxVisitsAction = $action !== null ? self::parseMaxVisitsAction($action) : $currentAction;

        $apiManagement = $options->has('apiManagement')
            ? $options->isTrue('apiManagement')
            : $link?->apiKey !== null;

        $webhookUrl = $options->getString('webhookUrl');
        $webhookEvents = $options->has('webhookEvents')
            ? self::parseEvents($options->getList('webhookEvents'), 'webhookEvents')
            : null;

        self::checkManagement($webhookUrl, $apiManagement, 'webhookUrl');

        $reminderEmail = $options->getString('reminderEmail');
        self::checkManagement($reminderEmail, $apiManagement, 'reminderEmail');

        return new self(
            $password,
            $expiresAt,
            $maxVisits,
            $maxVisitsAction,
            $apiManagement,
            $webhookUrl,
            $webhookEvents,
            MqttBrokerOptions::fromInput($options, $apiManagement),
            $reminderEmail,
            self::parseWebhookFormat($options->getString('webhookFormat'))
        );
    }
}
