<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Action\Link\AttachLinkAction;
use App\Action\Link\DetachLinkAction;
use App\Action\Link\TestLinkMqttAction;
use App\Action\Link\TestLinkWebhookAction;
use App\Action\Link\GetManagementKeyAction;
use App\Action\Link\RegenerateLinkIdAction;
use App\Domain\Instance\Enum\AssistantTool;
use App\Action\Trust\RequestLinkTrustAction;
use App\Action\Link\RegenerateLinkSlugAction;
use App\Action\Statistics\RankKeyLinksAction;

/**
 * Tools of the holder of a management key about the key itself, what it shares between its links, and the identifiers
 *  of a link.
 *
 * @author Claude
 */
final class McpOwnerTools
{
    private const array MANAGEMENT = ['identifier' => McpSchema::IDENTIFIER, 'apiKey' => McpSchema::API_KEY];

    /**
     * Tools about a management key and the links sharing it.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listKeyTools(): array
    {
        $apiKey = ['apiKey' => ['description' => 'Management key. Leave it out when the connection already sends one.']
            + McpSchema::API_KEY];

        return [
            new McpTool(
                AssistantTool::GetManagementKey,
                'Read a management key',
                'Read how many links a management key manages, how many it may manage, its latest link and the date it'
                    . ' expires.',
                GetManagementKeyAction::class,
                $apiKey,
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::CompareStatistics,
                'Compare the visits of the links of a key',
                'Rank the links of a management key by their visits over a period, the most visited first, up to 100. A'
                    . ' link that is missing had no visit.',
                RankKeyLinksAction::class,
                $apiKey + ['days' => McpSchema::DAYS],
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::AttachLink,
                'Move a short link to another management key',
                'Move a short link to an existing management key, which then manages it with its other links. The link'
                    . ' follows the webhook, the MQTT broker and the reminder of that key, and its former key no longer'
                    . ' opens it. Requires both keys.',
                AttachLinkAction::class,
                [
                    'identifier' => McpSchema::IDENTIFIER,
                    'apiKey' => ['description' => 'Current management key of the link.'] + McpSchema::API_KEY,
                    'targetApiKey' => [
                        'type' => 'string',
                        'description' => 'Management key the link moves to. Leave it out for the key of the connection.'
                    ]
                ],
                ['identifier', 'apiKey'],
                McpHints::writing(isDestructive: true, isIdempotent: true)
            ),
            new McpTool(
                AssistantTool::DetachLink,
                'Give a short link its own management key',
                'Take a short link off a management key shared with others. Its new key is in options.apiKey, once: give it'
                    . ' to the user. The webhook, the MQTT broker and the reminder stay with the former key. Requires that'
                    . ' key.',
                DetachLinkAction::class,
                self::MANAGEMENT,
                ['identifier'],
                McpHints::writing(isDestructive: true)
            )
        ];
    }

    /**
     * Tools about a link whose identifiers leaked, its trust and its destinations.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listLinkTools(): array
    {
        return [
            new McpTool(
                AssistantTool::RegenerateSlug,
                'Replace a leaked slug',
                'Give a short link a new random slug. The former short link stops working for good, and its slug is never'
                    . ' given back: ask the user to confirm first. Requires its management key.',
                RegenerateLinkSlugAction::class,
                self::MANAGEMENT,
                ['identifier'],
                McpHints::writing(isDestructive: true)
            ),
            new McpTool(
                AssistantTool::RegenerateId,
                'Replace a leaked UUID',
                'Give a short link a new random UUID. The addresses that use the former one stop working for good: ask the'
                    . ' user to confirm first. Requires its management key.',
                RegenerateLinkIdAction::class,
                self::MANAGEMENT,
                ['identifier'],
                McpHints::writing(isDestructive: true)
            ),
            new McpTool(
                AssistantTool::RequestTrust,
                'Ask for a short link to be trusted',
                'Ask the administrator to trust a short link, which then opens without a warning page. The link cannot be'
                    . ' changed until they answer. Only call it when the user asks for it. Requires its management key.',
                RequestLinkTrustAction::class,
                self::MANAGEMENT + [
                    'reason' => ['type' => 'string', 'description' => 'Why the link deserves trust, in the user\'s words.']
                ],
                ['identifier', 'reason'],
                McpHints::writing()
            ),
            new McpTool(
                AssistantTool::TestWebhook,
                'Test the webhook of a short link',
                'Send a test event to the webhook of a short link and tell whether it answered. A success turns a webhook'
                    . ' disabled by its failures on again. Requires its management key.',
                TestLinkWebhookAction::class,
                self::MANAGEMENT,
                ['identifier'],
                McpHints::writing(isOpenWorld: true)
            ),
            new McpTool(
                AssistantTool::TestMqtt,
                'Test the MQTT broker of a short link',
                'Publish a test event on the MQTT broker of a short link and tell whether it was acknowledged. A success'
                    . ' turns a broker disabled by its failures on again. Requires its management key.',
                TestLinkMqttAction::class,
                self::MANAGEMENT,
                ['identifier'],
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
        return [...self::listKeyTools(), ...self::listLinkTools()];
    }
}
