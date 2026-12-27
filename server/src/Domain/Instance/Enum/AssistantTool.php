<?php

declare(strict_types=1);

namespace App\Domain\Instance\Enum;

/**
 * Tools an AI assistant may call through the MCP server, by the name it calls them with. The administrator picks those
 *  the instance opens (see McpSettings).
 *
 * @author Claude
 */
enum AssistantTool: string
{
    case CreateLink = 'create_link';
    case CheckSlug = 'check_slug';
    case ReportLink = 'report_link';
    case GetLink = 'get_link';
    case ListLinks = 'list_links';
    case GetLinkStatistics = 'get_link_statistics';
    case UpdateLink = 'update_link';
    case SetLinkState = 'set_link_state';
    case RotateKey = 'rotate_key';
    case DeleteLink = 'delete_link';
    case CreateLinks = 'create_links';
    case InspectLink = 'inspect_link';
    case GetQrCode = 'get_qr_code';
    case GetManagementKey = 'get_management_key';
    case CompareStatistics = 'compare_statistics';
    case AttachLink = 'attach_link';
    case DetachLink = 'detach_link';
    case RegenerateSlug = 'regenerate_slug';
    case RegenerateId = 'regenerate_id';
    case RequestTrust = 'request_trust';
    case TestWebhook = 'test_webhook';
    case TestMqtt = 'test_mqtt';
    case SearchLinks = 'search_links';
    case GetStatistics = 'get_statistics';
    case ReleaseSlug = 'release_slug';
    case ListReports = 'list_reports';
    case ReviewReport = 'review_report';
    case ListTrustRequests = 'list_trust_requests';
    case ReviewTrustRequest = 'review_trust_request';
    case ListAccessKeys = 'list_access_keys';
    case CreateAccessKey = 'create_access_key';
    case UpdateAccessKey = 'update_access_key';
    case RevokeAccessKey = 'revoke_access_key';
    case GetSettings = 'get_settings';
    case UpdateSettings = 'update_settings';
    case SendTestEmail = 'send_test_email';

    /**
     * Names of every tool.
     *
     * @return list<string>
     *
     * @author Claude
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Tells whether the tool takes an administrator key.
     *
     * @author Claude
     */
    public function isAdministrator(): bool
    {
        return match ($this) {
            self::CreateLink, self::CheckSlug, self::ReportLink, self::GetLink, self::ListLinks,
            self::GetLinkStatistics, self::UpdateLink, self::SetLinkState, self::RotateKey, self::DeleteLink,
            self::CreateLinks, self::InspectLink, self::GetQrCode, self::GetManagementKey, self::CompareStatistics,
            self::AttachLink, self::DetachLink, self::RegenerateSlug, self::RegenerateId, self::RequestTrust,
            self::TestWebhook, self::TestMqtt => false,
            default => true
        };
    }

    /**
     * Tells whether the tool changes nothing: the read-only mode keeps it open (see McpSettings).
     *
     * @author Claude
     */
    public function isReadOnly(): bool
    {
        return match ($this) {
            self::CheckSlug, self::GetLink, self::ListLinks, self::GetLinkStatistics, self::InspectLink,
            self::GetQrCode, self::GetManagementKey, self::CompareStatistics, self::SearchLinks, self::GetStatistics,
            self::ListReports, self::ListTrustRequests, self::ListAccessKeys, self::GetSettings => true,
            default => false
        };
    }
}
