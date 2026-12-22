import * as m from "#lib/locales/messages.js";
import type { WebhookFormat } from "#lib/api/types.js";

/**
 * Service a webhook can send its messages to, with what the forms say about its address.
 *
 * @author Claude
 */
export type WebhookService = {
    value: WebhookFormat;
    label: () => string;
    help: () => string;
    placeholder: string;
    pattern: RegExp;
};

/**
 * Services a webhook can send its messages to, the reader's own endpoint first. The patterns are those of the API,
 * which refuses the address of another service.
 *
 * @author Claude
 */
export const WEBHOOK_SERVICES: WebhookService[] = [
    {
        value: "generic",
        label: m.webhook_service_generic,
        help: m.webhook_service_generic_help,
        placeholder: "https://",
        pattern: /^https:\/\/\S+$/i
    },
    {
        value: "discord",
        label: () => "Discord",
        help: m.webhook_service_discord_help,
        placeholder: "https://discord.com/api/webhooks/...",
        pattern: /^https:\/\/((canary|ptb)\.)?discord(app)?\.com\/api\/(v\d+\/)?webhooks\/\d+\/[\w-]+(\?\S*)?$/i
    },
    {
        value: "slack",
        label: () => "Slack",
        help: m.webhook_service_slack_help,
        placeholder: "https://hooks.slack.com/services/...",
        pattern: /^https:\/\/hooks\.slack(-gov)?\.com\/services\/\w+\/\w+\/\w+$/i
    },
    {
        value: "teams",
        label: () => "Microsoft Teams",
        help: m.webhook_service_teams_help,
        placeholder: "https://...",
        pattern: /^https:\/\/[\w.-]+\.(logic\.azure|api\.powerplatform)\.com(:\d+)?\/\S+$/i
    },
    {
        value: "mattermost",
        label: () => "Mattermost",
        help: m.webhook_service_mattermost_help,
        placeholder: "https://chat.example.org/hooks/...",
        pattern: /^https:\/\/[^/\s]+(\/\S+)?\/hooks\/[a-z0-9]{26}$/i
    },
    {
        value: "ntfy",
        label: () => "ntfy",
        help: m.webhook_service_ntfy_help,
        placeholder: "https://ntfy.sh/...",
        pattern: /^https:\/\/[^/\s]+\/[\w-]{1,64}(\?\S*)?$/i
    }
];

/**
 * Finds the service of a format.
 *
 * @param format Format of the webhook.
 * @author Claude
 */
export const findWebhookService = ( format: WebhookFormat ): WebhookService =>
    WEBHOOK_SERVICES.find( ( service ) => service.value === format ) ?? WEBHOOK_SERVICES[ 0 ];
