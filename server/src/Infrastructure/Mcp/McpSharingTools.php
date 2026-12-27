<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Action\Link\CreateLinkAction;
use App\Action\Link\PreviewLinkAction;
use App\Action\Link\GetLinkQrCodeAction;
use App\Domain\Instance\Enum\AssistantTool;

/**
 * Tools about several links at once, or about a link someone received, which need no management key.
 *
 * @phpstan-import-type Schema from McpSchema
 *
 * @author Claude
 */
final class McpSharingTools
{
    /**
     * Describes the links of a call that creates several.
     *
     * @return Schema
     *
     * @author Claude
     */
    private static function describeLinks(): array
    {
        return [
            'type' => 'array',
            'description' => sprintf('Links to create, up to %d in a call.', McpLinkBatch::MAX_LINKS),
            'items' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'description' => 'Address to shorten, with http:// or https://.'],
                    'slug' => ['type' => 'string', 'description' => 'Custom end of this short link. Random if left out.']
                ],
                'required' => ['url'],
                'additionalProperties' => false
            ]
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
            new McpTool(
                AssistantTool::CreateLinks,
                'Create several short links',
                'Shorten several web addresses with the same options. Each item of the result holds the link, or the error'
                    . ' of an address that was refused: the others are created all the same, so only send the refused ones'
                    . ' again. With apiManagement, the links share one management key, in options.apiKey of the first link'
                    . ' created, once: give it to the user. Each link counts in the daily quota.',
                CreateLinkAction::class,
                [
                    'links' => self::describeLinks(),
                    'apiManagement' => [
                        'type' => 'boolean',
                        'description' => 'Whether to create a management key for the links. Without a key, they can never be'
                            . ' changed. When the connection or apiKey gives a key, the links join it instead.'
                    ],
                    'apiKey' => McpSchema::API_KEY
                ] + McpSchema::describeOptions(),
                ['links'],
                McpHints::writing(isOpenWorld: true)
            ),
            new McpTool(
                AssistantTool::InspectLink,
                'See where a short link leads',
                'Read the address behind a short link without opening it or counting a visit. A link with a password or a'
                    . ' visit limit does not tell it. A disabled link, or one under review after reports, is refused.'
                    . ' "trusted" means that the administrator vouches for the link. False does not mean dangerous, and'
                    . ' nothing here proves that the page is safe.',
                PreviewLinkAction::class,
                ['identifier' => McpSchema::IDENTIFIER],
                ['identifier'],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::GetQrCode,
                'Draw the QR code of a short link',
                'Draw the QR code that opens a short link, as a PNG image.',
                GetLinkQrCodeAction::class,
                ['identifier' => McpSchema::IDENTIFIER],
                ['identifier'],
                McpHints::reading()
            )
        ];
    }
}
