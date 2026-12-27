<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Link\Enum\LinkSort;
use App\Domain\Link\Enum\LinkState;
use App\Action\Link\ReleaseSlugAction;
use App\Action\Link\SearchLinksAction;
use App\Action\Report\ListReportsAction;
use App\Domain\Report\Enum\ReportStatus;
use App\Action\Report\ReviewReportAction;
use App\Domain\Instance\Enum\AssistantTool;
use App\Action\Trust\ListTrustRequestsAction;
use App\Domain\Trust\Enum\TrustRequestStatus;
use App\Action\Trust\ReviewTrustRequestAction;
use App\Action\Statistics\GetInstanceStatisticsAction;

/**
 * Tools of the administrator about the links, and those of McpInstanceTools, closed on a new instance (see McpSettings). They take the administrator key of the
 *  connection only, never an argument: a key written in a conversation would give the whole instance to its readers.
 *
 * @author Claude
 */
final class McpAdminTools
{
    /**
     * Describes the identifier of a report, a trust request or an access key.
     *
     * @return array{type: string, description: string}
     *
     * @author Claude
     */
    private static function describeId(string $listTool): array
    {
        return ['type' => 'string', 'description' => sprintf('Identifier given by %s.', $listTool)];
    }

    /**
     * Describes an argument taking one of the values.
     *
     * @param list<string> $values
     * @return array{type: string, enum: list<string>, description: string}
     *
     * @author Claude
     */
    private static function describeChoice(array $values, string $description): array
    {
        return ['type' => 'string', 'enum' => $values, 'description' => $description];
    }

    /**
     * Tools about every link of the instance.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listLinkTools(): array
    {
        return [
            new McpTool(
                AssistantTool::SearchLinks,
                'Search every short link',
                'Search the short links of the whole instance by a part of their slug or address, or by UUID.'
                    . ' The administrator key also opens get_link, update_link and the other tools on them.',
                SearchLinksAction::class,
                [
                    'query' => ['type' => 'string', 'description' => 'Text to find. Every link if left out.'],
                    'state' => self::describeChoice(array_column(LinkState::cases(), 'value'), 'State to keep.'),
                    'sort' => self::describeChoice(array_column(LinkSort::cases(), 'value'), 'Order of the links.'),
                    'page' => McpSchema::PAGE
                ],
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::GetStatistics,
                'Read the statistics of the instance',
                'Read the links and the visits of the whole instance over a period.',
                GetInstanceStatisticsAction::class,
                ['days' => McpSchema::DAYS],
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::ReleaseSlug,
                'Release a retired slug',
                'Let the links take again a slug a former link gave up. The old short link, if someone still has it, may'
                    . ' then lead to another address.',
                ReleaseSlugAction::class,
                ['slug' => ['type' => 'string', 'description' => 'Slug to release.']],
                ['slug'],
                McpHints::writing(isDestructive: true, isIdempotent: true)
            )
        ];
    }

    /**
     * Tools that review the reports and the trust requests.
     *
     * @return list<McpTool>
     *
     * @author Claude
     */
    private static function listReviewTools(): array
    {
        $decisions = [ReportStatus::Accepted->value, ReportStatus::Rejected->value];

        return [
            new McpTool(
                AssistantTool::ListReports,
                'List the reports',
                'List the reports the visitors filed on the short links.',
                ListReportsAction::class,
                [
                    'status' => self::describeChoice(array_column(ReportStatus::cases(), 'value'), 'Pending if left out.'),
                    'page' => McpSchema::PAGE
                ],
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::ReviewReport,
                'Review a report',
                'Accept a report, which disables the link, or reject it. The author gets the outcome by email. Give the'
                    . ' user the link and the reason, and wait for their decision first.',
                ReviewReportAction::class,
                [
                    'id' => self::describeId('list_reports'),
                    'status' => self::describeChoice($decisions, 'Decision of the user.'),
                    'trusted' => [
                        'type' => 'boolean',
                        'description' => 'Whether to also trust the link of a rejected report.'
                    ]
                ],
                ['id', 'status'],
                McpHints::writing(isDestructive: true, isOpenWorld: true)
            ),
            new McpTool(
                AssistantTool::ListTrustRequests,
                'List the trust requests',
                'List the requests of the creators who want their short link trusted, without a warning page.',
                ListTrustRequestsAction::class,
                [
                    'status' => self::describeChoice(
                        array_column(TrustRequestStatus::cases(), 'value'),
                        'Pending if left out.'
                    ),
                    'page' => McpSchema::PAGE
                ],
                [],
                McpHints::reading()
            ),
            new McpTool(
                AssistantTool::ReviewTrustRequest,
                'Review a trust request',
                'Accept a trust request, which trusts the link, or reject it. Give the user the link and the reason, and'
                    . ' wait for their decision first. A request made for another address than the one the link has'
                    . ' now can only be rejected.',
                ReviewTrustRequestAction::class,
                [
                    'id' => self::describeId('list_trust_requests'),
                    'status' => self::describeChoice($decisions, 'Decision of the user.')
                ],
                ['id', 'status'],
                McpHints::writing(isDestructive: true)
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
        return [...self::listLinkTools(), ...self::listReviewTools(), ...McpInstanceTools::all()];
    }
}
