<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Action\Instance\GetInstanceAction;
use App\Domain\Instance\Enum\AssistantTool;
use App\Action\Instance\SendTestEmailAction;
use App\Action\Instance\UpdateInstanceAction;
use App\Action\AccessKey\ListAccessKeysAction;
use App\Action\AccessKey\CreateAccessKeyAction;
use App\Action\AccessKey\RevokeAccessKeyAction;
use App\Action\AccessKey\UpdateAccessKeyAction;
use App\Domain\AccessKey\Enum\AccessKeyCapability;

/**
 * Tools of the administrator about the access keys and the settings of the instance (see McpAdminTools).
 *
 * @author Claude
 */
final class McpInstanceTools
{
    /**
     * Settings UpdateInstanceAction takes, by type, that an assistant may change. An assistant tricked by a text it reads
     *  must neither open tools to itself, nor weaken a protection of the instance or the masking of the logs, nor have
     *  links deleted, nor send its emails, its events, its visitors or the visits of its pages elsewhere: every setting
     *  missing here is only changed on the website, `legal` included, which gives the address the visitors write to
     *  about their personal data.
     *
     * @author Claude
     */
    private const array SETTINGS = [
        'boolean' => ['linkCreation', 'webhooks', 'mqtt', 'expiration'],
        'integer' => ['expirationDays', 'maxLinksPerKey', 'randomSlugLength'],
        'object' => ['managementKeys', 'statistics', 'trustRequests']
    ];

    /**
     * Describes the arguments giving an access key its rights. `admin` is refused: the key, shown in the conversation,
     *  would open the whole instance outside the tools the administrator allows.
     *
     * @return array<string, array{type: string, description: string}&array<string, mixed>>
     *
     * @author Claude
     */
    private static function describeRights(): array
    {
        $capabilities = array_values(array_diff(
            AccessKeyCapability::values(),
            [AccessKeyCapability::Admin->value]
        ));

        return [
            'capabilities' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'enum' => $capabilities],
                'description' => 'What the key allows. An administrator key is only created on the website.'
            ],
            'allowedOrigins' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'description' => 'Origins of the websites that send the key from a browser, with private_api.'
            ],
            'expiresAt' => [
                'type' => 'string',
                'description' => 'Date the key expires, in ISO 8601 format. Empty for a key that never expires.'
            ]
        ];
    }

    /**
     * Describes the settings, each one left out keeping its value.
     *
     * @return array<string, array{type: string, description: string}&array<string, mixed>>
     *
     * @author Claude
     */
    private static function describeSettings(): array
    {
        $properties = [];

        foreach (self::SETTINGS as $type => $names) {
            foreach ($names as $name) {
                $properties[$name] = ['type' => $type, 'description' => 'Same as in get_settings.'];
            }
        }

        return $properties;
    }

    /**
     * Tools that manage the access keys.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listAccessKeyTools(): array
    {
        $id = ['id' => ['type' => 'string', 'description' => 'Identifier given by list_access_keys.']];

        return [
            new McpTool(
                AssistantTool::ListAccessKeys,
                'List the access keys',
                'List the access keys of the instance and what they allow, without their value.',
                ListAccessKeysAction::class,
                [],
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::CreateAccessKey,
                'Create an access key',
                'Create an access key. Its value is in the result, once: give it to the user.',
                CreateAccessKeyAction::class,
                ['name' => ['type' => 'string', 'description' => 'Name telling who uses the key.']]
                    + self::describeRights()
                    + ['assistantTools' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'enum' => AssistantTool::values()],
                        'description' => 'Tools of this server the key is limited to. Every open one if empty.'
                    ]],
                ['name', 'capabilities'],
                McpHints::writing()
            ),
            new McpTool(
                AssistantTool::UpdateAccessKey,
                'Update an access key',
                'Change the name of an access key, what it allows, or when it expires. An argument left out keeps'
                    . ' its value. An administrator key and an expired key are refused.',
                UpdateAccessKeyAction::class,
                $id
                    + ['name' => ['type' => 'string', 'description' => 'New name telling who uses the key.']]
                    + self::describeRights(),
                ['id'],
                McpHints::writing(isDestructive: true, isIdempotent: true)
            ),
            new McpTool(
                AssistantTool::RevokeAccessKey,
                'Revoke an access key',
                'Revoke an access key for good. This cannot be undone: ask the user to confirm first. An administrator'
                    . ' key is refused.',
                RevokeAccessKeyAction::class,
                $id,
                ['id'],
                McpHints::writing(isDestructive: true, isIdempotent: true)
            )
        ];
    }

    /**
     * Tools about the settings of the instance.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listSettingsTools(): array
    {
        return [
            new McpTool(
                AssistantTool::GetSettings,
                'Read the settings',
                'Read the settings of the instance. No secret is given, only whether one is set.',
                GetInstanceAction::class,
                [],
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::UpdateSettings,
                'Update the settings',
                'Change settings of the instance. A setting left out keeps its value, but a group replaces the whole'
                    . ' group: read it with get_settings, then send it whole with the change. Leave the secrets and the'
                    . ' "has..." fields out: the secrets are kept, and are only changed on the website, like the settings without'
                    . ' an argument here.',
                UpdateInstanceAction::class,
                self::describeSettings(),
                [],
                McpHints::writing(isDestructive: true, isIdempotent: true)
            ),
            new McpTool(
                AssistantTool::SendTestEmail,
                'Send a test email',
                'Send an email to check the mail server of the settings.',
                SendTestEmailAction::class,
                ['email' => ['type' => 'string', 'description' => 'Address to send the email to.']],
                ['email'],
                McpHints::writing(isOpenWorld: true)
            )
        ];
    }

    /**
     * Lists the tools.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    public static function all(): array
    {
        return [...self::listAccessKeyTools(), ...self::listSettingsTools()];
    }
}
