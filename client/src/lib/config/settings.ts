import * as m from "#lib/locales/messages.js";
import { SLUG_LENGTH } from "#lib/utils/url.js";
import { EMPTY_LEGAL_FACTS } from "./legal.js";
import { EXPIRATION_DAYS_MAX } from "#lib/utils/expiration.js";
import { LINK_EVENTS } from "#lib/config/shortener.js";
import type { OperatorEvent, InstanceSettingsInput } from "#lib/api/types.js";

/**
 * Console command that creates an access key on the server, which replaces a lost administrator key.
 *
 * @author Claude
 */
export const ACCESS_KEY_COMMAND = "php bin/console app:access-key";

/**
 * Words the custom slugs of a new instance cannot hold, the defaults of the API: those of a sign-in page, and the
 * brands and public services phishing imitates the most.
 *
 * @author Claude
 */
const DEFAULT_RESERVED_SLUGS = [
    "2fa",
    "account",
    "admin",
    "administrator",
    "airbnb",
    "aliexpress",
    "amazon",
    "ameli",
    "amende",
    "amendes",
    "americanexpress",
    "antai",
    "ants",
    "apple",
    "auth",
    "authentication",
    "bank",
    "banque",
    "banquepopulaire",
    "barclays",
    "binance",
    "bnp",
    "bnpparibas",
    "boursobank",
    "boursorama",
    "caf",
    "caissedepargne",
    "chronopost",
    "cic",
    "coinbase",
    "colissimo",
    "compte",
    "connexion",
    "cpam",
    "cpf",
    "creditagricole",
    "creditmutuel",
    "critair",
    "dhl",
    "discord",
    "doctolib",
    "docusign",
    "dpd",
    "dropbox",
    "ebay",
    "edf",
    "engie",
    "facebook",
    "fedex",
    "franceconnect",
    "francetravail",
    "gendarmerie",
    "gmail",
    "google",
    "gouv",
    "helpdesk",
    "hsbc",
    "icloud",
    "impot",
    "impots",
    "instagram",
    "labanquepostale",
    "laposte",
    "lcl",
    "leboncoin",
    "ledger",
    "linkedin",
    "login",
    "logon",
    "mastercard",
    "metamask",
    "microsoft",
    "mondialrelay",
    "motdepasse",
    "n26",
    "netflix",
    "office365",
    "onedrive",
    "otp",
    "outlook",
    "paiement",
    "password",
    "payment",
    "paypal",
    "revolut",
    "royalmail",
    "santander",
    "secure",
    "security",
    "sfr",
    "sharepoint",
    "signin",
    "signup",
    "sncf",
    "societegenerale",
    "steam",
    "support",
    "telegram",
    "tiktok",
    "trezor",
    "urssaf",
    "usps",
    "verification",
    "verify",
    "vinted",
    "wallet",
    "webmail",
    "wellsfargo",
    "whatsapp"
];

/**
 * Domains whose links skip the warning page on a new instance, the defaults of the API.
 *
 * @author Claude
 */
const DEFAULT_TRUSTED_DOMAINS = [
    "dailymotion.com",
    "youtube.com",
    "ecosia.org",
    "x.com",
    "facebook.com",
    "twitter.com",
    "twitch.tv",
    "vimeo.com",
    "spotify.com",
    "tiktok.com",
    "soundcloud.com",
    "instagram.com",
    "whatsapp.com",
    "apple.com",
    "amazon.com",
    "netflix.com",
    "paypal.com",
    "reddit.com",
    "stackoverflow.com",
    "wikipedia.org",
    "bing.com",
    "yahoo.com",
    "pinterest.com",
    "ebay.com",
    "airbnb.com",
    "uber.com",
    "lyft.com",
    "mozilla.org",
    "amd.com",
    "bbc.com",
    "cnn.com",
    "openai.com",
    "quora.com",
    "coursera.org",
    "edx.org",
    "udemy.com",
    "kickstarter.com",
    "deezer.com",
    "fiverr.com",
    "freelancer.com",
    "telegram.org",
    "protonmail.com",
    "ycombinator.com",
    "producthunt.com",
    "hackernews.com",
    "imdb.com",
    "rottentomatoes.com",
    "crunchbase.com",
    "indeed.com",
    "glassdoor.com"
];

/**
 * Settings of a new instance, the defaults of the API: the CAPTCHA, the rate limits and the check of the target
 * addresses on, every other group off, the secrets unset, the brokers of the links restricted to the TLS ports.
 *
 * @author Claude
 */
export const DEFAULT_SETTINGS: InstanceSettingsInput = {
    frontendUrl: "",
    expirationDays: 365,
    mqttTlsPortsOnly: true,
    maxLinksPerKey: 100,
    randomSlugLength: 8,
    reservedSlugs: DEFAULT_RESERVED_SLUGS,
    trustedDomains: DEFAULT_TRUSTED_DOMAINS,
    linkQuotas: {
        perClient: 10,
        perBlock: 100,
        perSite: 10,
        perClientSite: 5,
        checksPerClient: 30,
        checksPerBlock: 300,
        batchSize: 10
    },
    targetCheck: { enabled: true, acceptedStatuses: [ "200-299" ], maxRedirects: 1 },
    customSlugs: { minLength: SLUG_LENGTH.min, maxLength: SLUG_LENGTH.max, reuse: false },
    managementKeys: { validityMonths: 3, graceDays: 30 },
    reports: {
        clientDays: 30,
        perClientDaily: 10,
        lockingReports: 3,
        trustedMax: 10,
        lockOnThreat: true,
        freezeLinks: true,
        emailDays: 30,
        retentionDays: 365
    },
    statistics: { retentionDays: 365, referrerHosts: 100 },
    unvisitedLinks: { enabled: true, days: 365 },
    captcha: { enabled: true },
    safeBrowsing: { enabled: false, apiKey: null, blockWhenUnavailable: true, checksPerClient: 200 },
    privateApi: { enabled: false, allowedOrigins: [], key: null },
    rateLimits: {
        enabled: true,
        readApi: 60,
        writeApi: 30,
        webhook: 60,
        passwordChecks: 20,
        passwordFailures: 10,
        linkPasswordFailures: 100
    },
    trustRequests: { delayDays: 30, retentionDays: 365 },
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
    analytics: { enabled: false, endpoint: "", projectId: "", environment: "", respectDnt: true },
    legal: { ...EMPTY_LEGAL_FACTS }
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
 * Sections of the settings of the instance, in the order of the form, each with the identifier of its title. A section
 * gathers the groups an administrator sets up together.
 *
 * @author Claude
 */
export const SETTINGS_SECTIONS = {
    site: { id: "settings-site", title: m.settings_section_site },
    protection: { id: "settings-protection", title: m.settings_section_protection },
    links: { id: "settings-links", title: m.settings_section_links },
    reports: { id: "settings-reports", title: m.settings_section_reports },
    notifications: { id: "settings-notifications", title: m.settings_section_notifications }
};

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
 * Range the API accepts for each number that sets a rule of the links.
 *
 * @author Claude
 */
export const SETTING_RANGES = {
    quota: { min: 1, max: 100_000 },
    batchSize: { min: 1, max: 50 },
    redirects: { min: 0, max: 5 },
    expirationDays: { min: 7, max: EXPIRATION_DAYS_MAX },
    slugLength: SLUG_LENGTH,
    randomSlugLength: { min: 6, max: SLUG_LENGTH.max },
    linksPerKey: { min: 1, max: 10_000 },
    keyValidityMonths: { min: 1, max: 60 },
    keyGraceDays: { min: 1, max: 365 },
    reports: { min: 1, max: 1_000 },
    reportDays: { min: 1, max: 365 },
    retentionDays: { min: 7, max: 365 },
    referrerHosts: { min: 0, max: 1_000 },
    unvisitedDays: { min: 30, max: 3_650 },
    trustDelay: { min: 1, max: 365 },
    archiveDays: { min: 30, max: 3_650 },
    passwords: { min: 1, max: 1_000 },
    linkPasswords: { min: 2, max: 100_000 }
};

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
