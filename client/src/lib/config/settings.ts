import * as m from "#lib/locales/messages.js";
import { LINK_EVENTS } from "#lib/config/shortener.js";
import type { OperatorEvent, InstanceSettingsInput } from "#lib/api/types.js";

/**
 * Console command that creates an access key on the server, which replaces a lost administrator key.
 *
 * @author Claude
 */
export const ACCESS_KEY_COMMAND = "php bin/console app:access-key";

/**
 * Settings of a new instance, the defaults of the API: every group off, the secrets unset, the brokers of the links
 * restricted to the TLS ports.
 *
 * @author Claude
 */
export const DEFAULT_SETTINGS: InstanceSettingsInput = {
    frontendUrl: "",
    mqttTlsPortsOnly: true,
    maxLinksPerKey: 100,
    captcha: { enabled: false },
    safeBrowsing: { enabled: false, apiKey: null, blockWhenUnavailable: true },
    privateApi: { enabled: false, allowedOrigins: [], key: null },
    rateLimits: { enabled: false, readApi: 60, writeApi: 30, webhook: 60 },
    smtp: { enabled: false, host: "", port: 587, implicitTls: false, username: "", password: null },
    operatorWebhook: { enabled: false, url: "", format: "generic", events: [], secret: null },
    operatorMqtt: {
        enabled: false,
        host: "",
        port: 1883,
        username: "",
        password: null,
        tls: false,
        tlsCaFile: "",
        topicPrefix: "raven",
        qos: 1,
        retain: false,
        events: []
    },
    analytics: { enabled: false, endpoint: "", projectId: "", environment: "", respectDnt: true }
};

/**
 * Events the destinations of the operator can receive: those of the links, then the reports and the trust requests
 * only the operator receives.
 *
 * @author Claude
 */
export const OPERATOR_EVENTS: { value: OperatorEvent; label: () => string }[] = [
    ...LINK_EVENTS,
    { value: "link.reported", label: m.options_event_reported },
    { value: "link.trust_requested", label: m.options_event_trust_requested }
];

/**
 * Groups of the settings of the instance, in the order of the form, each with the identifier of its title.
 *
 * @author Claude
 */
export const SETTINGS_GROUPS = [
    { id: "settings-website", title: m.settings_website },
    { id: "settings-captcha", title: m.settings_captcha },
    { id: "settings-safe-browsing", title: m.settings_safe_browsing },
    { id: "settings-private-api", title: m.settings_private_api },
    { id: "settings-rate-limits", title: m.settings_rate_limits },
    { id: "settings-destinations", title: m.settings_destinations },
    { id: "settings-keys", title: m.settings_keys },
    { id: "settings-smtp", title: m.settings_smtp },
    { id: "settings-webhook", title: m.settings_webhook },
    { id: "settings-mqtt", title: m.settings_mqtt },
    { id: "settings-analytics", title: m.settings_analytics }
];

/**
 * Ports a server expects an encrypted connection on from the first byte: SMTP with implicit TLS, and MQTT.
 *
 * @author Claude
 */
export const TLS_PORTS = { smtp: 465, mqtt: 8883 };

/**
 * Largest number of requests or events a minute the API accepts for a rate limit.
 *
 * @author Claude
 */
export const RATE_LIMIT_MAX = 100_000;

/**
 * Largest number of links the API accepts for the cap of a management key.
 *
 * @author Claude
 */
export const KEY_LINKS_MAX = 10_000;

/**
 * Colour of the line under a field of the settings: red while the API refuses the field, muted otherwise.
 *
 * @author Claude
 */
export const HELPER_TONE = { error: "text-red-700 dark:text-red-400", help: "text-zinc-600 dark:text-zinc-400" };

/**
 * Page of Google that explains how to get a Safe Browsing API key.
 *
 * @author Claude
 */
export const SAFE_BROWSING_GUIDE_URL = "https://developers.google.com/safe-browsing/v4/get-started";

/**
 * Setup guide of the API, on the public mirror of the repository.
 *
 * @author Claude
 */
export const SETUP_GUIDE_URL = "https://github.com/FlorianLeChat/Raven-Url-Shortener/blob/master/SETUP.md";
