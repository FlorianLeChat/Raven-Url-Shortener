<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Enum\WebhookFormat;
use App\Domain\Link\Enum\MaxVisitsAction;
use App\Domain\Statistics\ValueObject\Period;

/**
 * Arguments several tools share, in JSON Schema, and the check of the arguments of a call against the schema of its
 *  tool.
 *
 * @phpstan-type ValueSchema array{
 *     type: string|list<string>,
 *     description?: string,
 *     default?: int,
 *     enum?: list<int|string>
 * }
 * @phpstan-type ItemSchema array{
 *     type: string|list<string>,
 *     description?: string,
 *     enum?: list<int|string>,
 *     properties?: array<string, ValueSchema>,
 *     required?: list<string>,
 *     additionalProperties?: bool
 * }
 * @phpstan-type Schema array{
 *     type: string|list<string>,
 *     description?: string,
 *     default?: int,
 *     enum?: list<int|string>,
 *     items?: ItemSchema,
 *     properties?: array<string, ValueSchema>,
 *     required?: list<string>,
 *     additionalProperties?: bool
 * }
 *
 * @author Claude
 */
final class McpSchema
{
    public const array IDENTIFIER = [
        'type' => 'string',
        'description' => 'Slug or UUID of the short link.'
    ];

    public const array API_KEY = [
        'type' => 'string',
        'description' => 'Management key of the link. Leave it out when the connection already sends one.'
    ];

    public const array PAGE = ['type' => 'integer', 'description' => 'Page to read, from 1.', 'default' => 1];

    public const array DAYS = [
        'type' => 'integer',
        'enum' => Period::LENGTHS,
        'description' => 'Number of days to read, today included.',
        'default' => Period::DEFAULT_LENGTH
    ];

    /**
     * Describes the options of a link, which take null to remove them from an existing one.
     *
     * @return array<string, Schema>
     *
     * @author Claude
     */
    public static function describeOptions(): array
    {
        return [
            'password' => [
                'type' => ['string', 'null'],
                'description' => 'Password asked before the link opens, 8 to 72 bytes.'
            ],
            'expiresAt' => [
                'type' => ['string', 'null'],
                'description' => 'Date the link expires, in ISO 8601 format, such as 2027-01-31T12:00:00Z.'
            ],
            'maxVisits' => [
                'type' => ['integer', 'null'],
                'description' => 'Number of visits after which the link stops working.'
            ],
            'maxVisitsAction' => [
                'type' => 'string',
                'enum' => array_column(MaxVisitsAction::cases(), 'value'),
                'description' => 'What happens to the link once maxVisits is reached.'
            ]
        ] + self::describeKeyOptions();
    }

    /**
     * Describes the options held by the management key, which every link of that key shares. The credentials of the MQTT
     *  broker have no argument: anyone who reads the conversation would read them.
     *
     * @return array<string, Schema>
     *
     * @author Claude
     */
    public static function describeKeyOptions(): array
    {
        $events = [
            'type' => 'array',
            'items' => ['type' => 'string', 'enum' => array_column(LinkEvent::ownerEvents(), 'value')]
        ];

        return [
            'webhookUrl' => [
                'type' => ['string', 'null'],
                'description' => 'HTTPS address called at each event of the links of the management key. A generic one must'
                    . ' answer a verification request. The secret signing the calls is in options.webhook.secret, once:'
                    . ' give it to the user. Requires a management key.'
            ],
            'webhookFormat' => [
                'type' => 'string',
                'enum' => array_column(WebhookFormat::cases(), 'value'),
                'description' => 'Service the webhook belongs to. Generic if left out.'
            ],
            'webhookEvents' => $events + ['description' => 'Events sent to the webhook. All of them if empty.'],
            'mqttUrl' => [
                'type' => ['string', 'null'],
                'description' => 'Address of an MQTT broker that receives the events, such as mqtts://broker.example.com:8883.'
                    . ' If the broker needs a user name and a password, the user sets it on the website: never ask for'
                    . ' them. Requires a management key and mqttTopic.'
            ],
            'mqttTopic' => ['type' => 'string', 'description' => 'Topic the events are published under.'],
            'mqttEvents' => $events + ['description' => 'Events sent to the broker. All of them if empty.'],
            'reminderEmail' => [
                'type' => ['string', 'null'],
                'description' => 'Address reminded before the management key expires, once its owner has confirmed it from'
                    . ' the email they receive. Requires a management key.'
            ]
        ];
    }

    /**
     * Tells whether the value has one of the JSON types.
     *
     * @param string|list<string> $types
     *
     * @author Claude
     */
    private static function hasType(mixed $value, string|array $types): bool
    {
        $type = match (true) {
            $value === null => 'null',
            is_int($value) => 'integer',
            is_bool($value) => 'boolean',
            is_string($value) => 'string',
            is_array($value) && !array_is_list($value) => 'object',
            $value === [] && in_array('object', (array) $types, true) => 'object',
            is_array($value) => 'array',
            default => 'other'
        };

        return in_array($type, (array) $types, true);
    }

    /**
     * Finds what is wrong with a value: its type, a choice its schema does not list, then the same in the items of a
     *  list and the properties of an object.
     *
     * @param Schema $schema
     *
     * @author Claude
     */
    private static function findValueProblem(string $path, mixed $value, array $schema): ?string
    {
        if (!self::hasType($value, $schema['type'])) {
            return sprintf('The argument "%s" must be of type %s.', $path, implode(' or ', (array) $schema['type']));
        }

        $choices = $schema['enum'] ?? null;

        if ($choices !== null && !in_array($value, $choices, true)) {
            return sprintf('The argument "%s" must be one of: %s.', $path, implode(', ', $choices));
        }

        if (!is_array($value)) {
            return null;
        }

        if (isset($schema['properties'])) {
            return self::findProblem($value, $schema['properties'], $schema['required'] ?? [], $path . '.');
        }

        $itemSchema = $schema['items'] ?? null;

        if ($itemSchema === null) {
            return null;
        }

        foreach ($value as $index => $item) {
            $problem = self::findValueProblem(sprintf('%s[%s]', $path, $index), $item, $itemSchema);

            if ($problem !== null) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * Finds the first problem of the arguments: one missing, unknown, of another type or outside its choices. The API
     *  checks the rest.
     *
     * @param array<array-key, mixed> $arguments
     * @param array<string, Schema> $properties
     * @param list<string> $required
     * @param string $prefix Path of the object holding the arguments, empty for those of the tool.
     * @return string|null Null when nothing is wrong.
     *
     * @author Claude
     */
    public static function findProblem(
        array $arguments,
        array $properties,
        array $required,
        string $prefix = ''
    ): ?string {
        foreach ($required as $name) {
            if (!array_key_exists($name, $arguments)) {
                return sprintf('The argument "%s" is required.', $prefix . $name);
            }
        }

        foreach ($arguments as $name => $value) {
            $path = $prefix . $name;
            $schema = $properties[$name] ?? null;
            $problem = $schema !== null
                ? self::findValueProblem($path, $value, $schema)
                : sprintf('The argument "%s" does not exist.', $path);

            if ($problem !== null) {
                return $problem;
            }
        }

        return null;
    }
}
