<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Action\Link\CheckSlugAction;
use App\Action\Link\CreateLinkAction;
use App\Action\Link\DeleteLinkAction;
use App\Action\Link\ReplaceLinkAction;
use App\Action\Link\ListKeyLinksAction;
use App\Action\Link\SetLinkStateAction;
use App\Action\Report\ReportLinkAction;
use App\Action\Link\GetManagedLinkAction;
use App\Action\Link\RotateLinkApiKeyAction;
use App\Domain\Instance\Enum\AssistantTool;
use App\Action\Link\ListManagementKeyLinksAction;
use App\Action\Statistics\GetLinkStatisticsAction;

/**
 * Tools the API offers to the AI assistants, in the order they are listed; McpServer leaves out those the caller cannot
 *  use. Their texts are in English: a language model reads them, not a person.
 * None reads a link as a visitor would, since it would count a visit. This class holds the tools about one link, and
 *  McpSharingTools, McpOwnerTools and McpAdminTools the others.
 *
 * @author Claude
 */
final class McpToolCatalogue
{
    /**
     * Tools that need no management key.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listCreationTools(): array
    {
        return [
            new McpTool(
                AssistantTool::CreateLink,
                'Create a short link',
                'Shorten a web address. The result gives the short link in shortUrl. Set apiManagement to true when'
                    . ' the user may want to change or delete the link later: the management key is in options.apiKey,'
                    . ' once, so give it to the user. Use create_links for several addresses.',
                CreateLinkAction::class,
                [
                    'url' => ['type' => 'string', 'description' => 'Address to shorten, with http:// or https://.'],
                    'slug' => [
                        'type' => 'string',
                        'description' => 'Custom end of the short link: letters, digits and hyphens. Random if left out.'
                    ],
                    'apiManagement' => [
                        'type' => 'boolean',
                        'description' => 'Whether to create a management key for the link. Without a key, the link can'
                            . ' never be changed. When the connection or apiKey gives a key, the link joins it instead.'
                    ],
                    'apiKey' => McpSchema::API_KEY
                ] + McpSchema::describeOptions(),
                ['url'],
                McpHints::writing(isOpenWorld: true)
            ),
            new McpTool(
                AssistantTool::CheckSlug,
                'Check a custom slug',
                'Tell whether a custom slug is still free, before creating a link with it.',
                CheckSlugAction::class,
                ['slug' => ['type' => 'string', 'description' => 'Custom end of the short link.']],
                ['slug'],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::ReportLink,
                'Report a short link',
                'Report a dangerous or illegal short link to the administrator. Only call it when the user asks for it.',
                ReportLinkAction::class,
                [
                    'identifier' => McpSchema::IDENTIFIER,
                    'reason' => ['type' => 'string', 'description' => 'What is wrong with the link, for the review.'],
                    'email' => [
                        'type' => 'string',
                        'description' => 'Address the outcome of the review is sent to, if the user wants it.'
                    ]
                ],
                ['identifier', 'reason'],
                McpHints::writing()
            )
        ];
    }

    /**
     * Tools that read a link through its management key.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listReadingTools(): array
    {
        $management = ['identifier' => McpSchema::IDENTIFIER, 'apiKey' => McpSchema::API_KEY];

        return [
            new McpTool(
                AssistantTool::GetLink,
                'Read a short link',
                'Read a short link and its options, without counting a visit. Requires its management key.',
                GetManagedLinkAction::class,
                $management,
                ['identifier'],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::ListLinks,
                'List the short links of a key',
                'List the short links of a management key, 20 a page: the key of the connection or of apiKey, or the key of'
                    . ' the link named by identifier. Leave identifier out when the user asks for their links.',
                ListKeyLinksAction::class,
                $management + ['page' => McpSchema::PAGE],
                [],
                McpHints::reading(),
                ListManagementKeyLinksAction::class
            ),
            new McpTool(
                AssistantTool::GetLinkStatistics,
                'Read the visits of a short link',
                'Read the visits of a short link by day, browser, operating system, device and referrer.'
                    . ' Requires its management key.',
                GetLinkStatisticsAction::class,
                $management + ['days' => McpSchema::DAYS],
                ['identifier'],
                McpHints::reading()
            )
        ];
    }

    /**
     * Tools that change a link through its management key.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listChangeTools(): array
    {
        $management = ['identifier' => McpSchema::IDENTIFIER, 'apiKey' => McpSchema::API_KEY];
        return [
            new McpTool(
                AssistantTool::UpdateLink,
                'Update a short link',
                'Change the target address, the slug or the options of a short link. An argument left out keeps its'
                    . ' value, and null removes the option. Changing the slug breaks the former short link.'
                    . ' Requires its management key.',
                ReplaceLinkAction::class,
                $management + [
                    'url' => ['type' => 'string', 'description' => 'New address the link leads to.'],
                    'slug' => ['type' => 'string', 'description' => 'New end of the short link.']
                ] + McpSchema::describeOptions(),
                ['identifier'],
                McpHints::writing(isDestructive: true, isIdempotent: true, isOpenWorld: true)
            ),
            new McpTool(
                AssistantTool::SetLinkState,
                'Enable or disable a short link',
                'Disable a short link, which then stops opening, or enable it again. Requires its management key. Only an'
                    . ' administrator can enable again a link that one of them disabled.',
                SetLinkStateAction::class,
                $management + [
                    'enabled' => ['type' => 'boolean', 'description' => 'True to enable the link, false to disable it.']
                ],
                ['identifier', 'enabled'],
                McpHints::writing(isIdempotent: true)
            ),
            new McpTool(
                AssistantTool::RotateKey,
                'Replace a management key',
                'Replace the management key of a short link, and of every link sharing it. The former key stops working'
                    . ' at once, and the new one is in options.apiKey, once: give it to the user.'
                    . ' Requires the current key.',
                RotateLinkApiKeyAction::class,
                $management,
                ['identifier'],
                McpHints::writing(isDestructive: true)
            ),
            new McpTool(
                AssistantTool::DeleteLink,
                'Delete a short link',
                'Delete a short link for good. This cannot be undone: ask the user to confirm first.'
                    . ' Requires its management key.',
                DeleteLinkAction::class,
                $management,
                ['identifier'],
                McpHints::writing(isDestructive: true, isIdempotent: true)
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
        return [
            ...self::listCreationTools(),
            ...self::listReadingTools(),
            ...self::listChangeTools(),
            ...McpSharingTools::all(),
            ...McpOwnerTools::all(),
            ...McpAdminTools::all()
        ];
    }

    /**
     * Finds a tool by its name.
     *
     * @author Claude
     */
    public static function find(string $name): ?McpTool
    {
        return array_find(self::all(), static fn (McpTool $tool): bool => $tool->name->value === $name);
    }
}
