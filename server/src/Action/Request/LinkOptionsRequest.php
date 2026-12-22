<?php

declare(strict_types=1);

namespace App\Action\Request;

use App\Domain\Link\ValueObject\OptionsInput;

/**
 * The `options` object of a body creating or replacing a link, read by LinkOptions through toInput().
 * A property stays uninitialized while the body leaves its option out: on a replacement, such an option keeps
 *  its current value, while a `null` or an empty value turns it off. OptionsInput tells the two apart.
 * The values keep the types of `openapi.yaml`: a visit limit may be an empty string, and the events are checked
 *  against LinkEvent by LinkOptions, with the error codes of the API.
 */
final class LinkOptionsRequest
{
    public ?string $password;

    public ?string $expiresAt;

    public int|string|null $maxVisits;

    public ?string $maxVisitsAction;

    public ?bool $apiManagement;

    public ?string $reminderEmail;

    public ?string $webhookUrl;

    public ?string $webhookFormat;

    /**
     * @var mixed[]|null
     */
    public ?array $webhookEvents;

    public ?string $mqttUrl;

    public ?string $mqttTopic;

    public ?string $mqttUsername;

    public ?string $mqttPassword;

    /**
     * @var mixed[]|null
     */
    public ?array $mqttEvents;

    /**
     * Options the body sends, even as `null`: the serializer only sets the properties it finds,
     *  and an uninitialized property is left out of get_object_vars().
     */
    public function toInput(): OptionsInput
    {
        return new OptionsInput(get_object_vars($this));
    }
}
