<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Instance\Enum\AssistantTool;

/**
 * JSON Schema of the bodies the tools answer in `structuredContent`, for the clients that read them without a language
 *  model. They follow the responders, and keep to the fields such a client acts on: most assistants put them in every
 *  conversation. A field may stay out of them, since the schemas accept unknown fields, but one removed or retyped
 *  must change here too.
 *
 * @author Claude
 */
final class McpOutputSchema
{
    private const array TEXT = ['type' => 'string'];
    private const array NUMBER = ['type' => 'integer'];
    private const array FLAG = ['type' => 'boolean'];
    private const array GROUP = ['type' => 'object'];
    private const array NULLABLE_TEXT = ['type' => ['string', 'null']];
    private const array NULLABLE_NUMBER = ['type' => ['integer', 'null']];

    /**
     * Describes an object whose fields are all there, except the optional ones.
     *
     * @param array<string, mixed> $properties
     * @param array<string, mixed> $optional
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function object(array $properties, array $optional = [], bool $isNullable = false): array
    {
        return [
            'type' => $isNullable ? ['object', 'null'] : 'object',
            'properties' => $properties + $optional,
            'required' => array_keys($properties)
        ];
    }

    /**
     * Describes a list.
     *
     * @param array<string, mixed> $items
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function list(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /**
     * Describes a page of results.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function page(array $item): array
    {
        return self::object([
            'items' => self::list($item),
            'total' => self::NUMBER,
            'page' => self::NUMBER,
            'pageSize' => self::NUMBER
        ]);
    }

    /**
     * Describes a date, as the API writes it.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function date(bool $isNullable = false): array
    {
        return ['type' => $isNullable ? ['object', 'null'] : 'object', 'properties' => ['date' => self::TEXT]];
    }

    /**
     * Describes a link a report or a trust request names. Its short address is there once the administrator has set the
     *  one of the website.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function linkReference(): array
    {
        return self::object(
            ['id' => self::TEXT, 'url' => self::TEXT, 'slug' => self::TEXT, 'enabled' => self::FLAG],
            ['shortUrl' => self::TEXT]
        );
    }

    /**
     * Describes a link. Its short address is there once the administrator has set the one of the website.
     *
     * @param array<string, mixed> $more Fields the endpoint adds to a link.
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function link(array $more = []): array
    {
        return self::object([
            'id' => self::TEXT,
            'url' => self::TEXT,
            'slug' => self::TEXT,
            'enabled' => self::FLAG,
            'options' => self::object([
                'expiresAt' => self::date(true),
                'visits' => self::NUMBER,
                'maxVisits' => self::NULLABLE_NUMBER,
                'apiKey' => self::NULLABLE_TEXT
            ])
        ] + $more, ['shortUrl' => self::TEXT]);
    }

    /**
     * Describes a trust request, without its link.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function trustFields(): array
    {
        return [
            'id' => self::TEXT,
            'reason' => self::TEXT,
            'status' => self::TEXT,
            'reviewedAt' => self::date(true),
            'createdAt' => self::date()
        ];
    }

    /**
     * Describes a report as the administrator reads it.
     *
     * @param array<string, mixed> $more Fields the endpoint adds to a report.
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function report(array $more = []): array
    {
        return self::object([
            'id' => self::TEXT,
            'link' => self::linkReference(),
            'source' => self::TEXT,
            'suspectedUrl' => self::NULLABLE_TEXT,
            'reason' => self::TEXT,
            'email' => self::NULLABLE_TEXT,
            'status' => self::TEXT,
            'reviewedAt' => self::date(true),
            'createdAt' => self::date(),
            'updatedAt' => self::date(true)
        ] + $more);
    }

    /**
     * Describes an access key.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function accessKey(): array
    {
        return self::object([
            'id' => self::TEXT,
            'name' => self::TEXT,
            'key' => self::NULLABLE_TEXT,
            'capabilities' => self::list(self::TEXT),
            'allowedOrigins' => self::list(self::TEXT),
            'assistantTools' => self::list(self::TEXT),
            'active' => self::FLAG,
            'createdAt' => self::date(),
            'expiresAt' => self::date(true),
            'revokedAt' => self::date(true),
            'current' => self::FLAG
        ]);
    }

    /**
     * Describes the days a statistic covers.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function period(): array
    {
        return self::object(['days' => self::NUMBER, 'from' => self::TEXT, 'to' => self::TEXT]);
    }

    /**
     * Describes the most visited links.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function topLinks(): array
    {
        return self::list(self::object(
            ['id' => self::TEXT, 'slug' => self::TEXT, 'visits' => self::NUMBER],
            ['shortUrl' => self::TEXT]
        ));
    }

    /**
     * Describes the visits of a link or of the instance.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function visitFields(): array
    {
        $byName = self::list(self::object(['name' => self::TEXT, 'visits' => self::NUMBER]));

        return [
            'total' => self::NUMBER,
            'daily' => self::list(self::object(['date' => self::TEXT, 'visits' => self::NUMBER])),
            'browsers' => $byName,
            'operatingSystems' => $byName,
            'devices' => $byName,
            'referrers' => self::object([
                'direct' => self::NUMBER,
                'external' => self::NUMBER,
                'hosts' => self::list(self::object(['host' => self::TEXT, 'visits' => self::NUMBER]))
            ])
        ];
    }

    /**
     * Describes the statistics of the instance.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function instanceStatistics(): array
    {
        return self::object([
            'period' => self::period(),
            'links' => self::object([
                'total' => self::NUMBER,
                'disabled' => self::NUMBER,
                'reported' => self::NUMBER,
                'trusted' => self::NUMBER,
                'created' => self::NUMBER,
                'createdDaily' => self::list(self::object(['date' => self::TEXT, 'links' => self::NUMBER]))
            ]),
            'pending' => self::object(['reports' => self::NUMBER, 'trustRequests' => self::NUMBER]),
            'visits' => self::object(self::visitFields()),
            'topLinks' => self::topLinks()
        ]);
    }

    /**
     * Describes the settings of the instance. Their groups are left open: the tool that changes them names their fields.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function settings(): array
    {
        return self::object([
            'initialized' => self::FLAG,
            'version' => self::TEXT,
            'features' => self::GROUP,
            'limits' => self::GROUP,
            'captcha' => self::GROUP,
            'analytics' => self::GROUP,
            'legal' => self::GROUP,
            'privacy' => self::GROUP,
            'updatedAt' => self::date(true),
            'caller' => self::GROUP,
            'settings' => self::GROUP
        ]);
    }

    /**
     * Describes the result of `create_links`: each item holds the link or the error of its address.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function batch(): array
    {
        return self::object([
            'items' => self::list(self::object(
                ['url' => self::TEXT],
                ['link' => self::link(), 'error' => self::GROUP]
            )),
            'created' => self::NUMBER,
            'failed' => self::NUMBER
        ]);
    }

    /**
     * Describes the other bodies about a link or its management key.
     *
     * @return array<string, mixed>|null
     *
     * @author Claude
     */
    private static function findDetail(AssistantTool $tool): ?array
    {
        return match ($tool) {
            AssistantTool::CheckSlug => self::object(['available' => self::FLAG]),
            AssistantTool::InspectLink => self::object([
                'slug' => self::TEXT,
                'url' => self::TEXT,
                'trusted' => self::FLAG,
                'expiresAt' => self::date(true),
                'createdAt' => self::date()
            ], ['shortUrl' => self::TEXT]),
            AssistantTool::GetManagementKey => self::object([
                'links' => self::NUMBER,
                'maxLinks' => self::NUMBER,
                'latestSlug' => self::NULLABLE_TEXT,
                'expiresAt' => self::date(true)
            ]),
            AssistantTool::TestWebhook => self::object([
                'delivered' => self::FLAG,
                'statusCode' => self::NULLABLE_NUMBER
            ]),
            AssistantTool::TestMqtt => self::object(['delivered' => self::FLAG]),
            AssistantTool::GetLinkStatistics => self::object(['period' => self::period()] + self::visitFields()),
            AssistantTool::CompareStatistics => self::object([
                'period' => self::period(),
                'items' => self::topLinks()
            ]),
            default => null
        };
    }

    /**
     * Finds the schema of the body of a tool, null for one without a body or answering an image.
     *
     * @return array<string, mixed>|null
     *
     * @author Claude
     */
    public static function find(AssistantTool $tool): ?array
    {
        return match ($tool) {
            AssistantTool::CreateLink, AssistantTool::UpdateLink, AssistantTool::SetLinkState,
            AssistantTool::RotateKey, AssistantTool::AttachLink, AssistantTool::DetachLink,
            AssistantTool::RegenerateSlug, AssistantTool::RegenerateId => self::link(),
            AssistantTool::GetLink => self::link([
                'trustRequest' => self::object(self::trustFields(), isNullable: true)
            ]),
            AssistantTool::ListLinks => self::page(self::link()),
            AssistantTool::SearchLinks => self::page(self::link(['totalVisits' => self::NUMBER])),
            AssistantTool::CreateLinks => self::batch(),
            AssistantTool::ReportLink => self::object([
                'id' => self::TEXT,
                'reason' => self::TEXT,
                'status' => self::TEXT,
                'createdAt' => self::date()
            ]),
            AssistantTool::ReviewReport => self::report(),
            AssistantTool::ListReports => self::page(self::report(['totalVisits' => self::NUMBER])),
            AssistantTool::RequestTrust, AssistantTool::ReviewTrustRequest => self::object(
                ['link' => self::linkReference()] + self::trustFields()
            ),
            AssistantTool::ListTrustRequests => self::page(self::object(
                ['link' => self::linkReference()] + self::trustFields()
            )),
            AssistantTool::ListAccessKeys => self::object(['items' => self::list(self::accessKey())]),
            AssistantTool::CreateAccessKey, AssistantTool::UpdateAccessKey,
            AssistantTool::RevokeAccessKey => self::accessKey(),
            AssistantTool::GetStatistics => self::instanceStatistics(),
            AssistantTool::GetSettings, AssistantTool::UpdateSettings => self::settings(),
            default => self::findDetail($tool)
        };
    }
}
