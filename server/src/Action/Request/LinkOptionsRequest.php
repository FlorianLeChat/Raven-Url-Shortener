<?php

declare(strict_types=1);

namespace App\Action\Request;

/**
 * The `options` object of a body creating or replacing a link, read by LinkOptions.
 * A property stays uninitialized while the body leaves its option out: on a replacement, such an option keeps
 *  its current value, while a `null` or an empty value turns it off. has() tells the two apart.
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

    public ?string $webhookUrl;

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
     * Tells whether the body sends the option, even as `null`: the serializer only sets the properties
     *  it finds, and an uninitialized property is left out of get_object_vars().
     */
    public function has(string $option): bool
    {
        return array_key_exists($option, get_object_vars($this));
    }

    /**
     * Value of a text option the body sends, `null` turned into the empty string that removes it,
     *  or null when the body leaves it out.
     */
    public function getString(string $option): ?string
    {
        if (!$this->has($option)) {
            return null;
        }

        $value = get_object_vars($this)[$option];

        return is_scalar($value) ? (string) $value : '';
    }
}
