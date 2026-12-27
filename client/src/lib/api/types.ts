/**
 * Events a webhook or an MQTT broker of a link can receive, as the API names them.
 *
 * @author Claude
 */
export type LinkEvent =
    | "link.visited"
    | "link.max_visits_reached"
    | "link.updated"
    | "link.deleted"
    | "link.expiring"
    | "link.expired"
    | "link.api_key_expiring"
    | "link.api_key_expired"
    | "link.trusted"
    | "link.report_reviewed";

/**
 * What a webhook receives: the JSON body of the event (`generic`), or a message in the format of a service.
 *
 * @author Claude
 */
export type WebhookFormat = "generic" | "discord" | "slack" | "teams" | "mattermost" | "ntfy";

/**
 * What happens to a link once its visit limit is reached.
 *
 * @author Claude
 */
export type MaxVisitsAction = "expire" | "delete";

/**
 * Date as the PHP back-end serializes it.
 *
 * @author Claude
 */
export type ApiDate = {
    date: string;
    timezone: string;
    timezone_type: number;
};

/**
 * Options sent with a new link, as `LinkOptionsInput` describes them in `server/openapi.yaml`.
 *
 * @author Claude
 */
export type LinkOptionsInput = {
    password?: string;
    mqttUrl?: string;
    expiresAt?: string;
    maxVisits?: number;
    mqttTopic?: string;
    webhookUrl?: string;
    mqttEvents?: LinkEvent[];
    mqttUsername?: string;
    mqttPassword?: string;
    apiManagement?: boolean;
    reminderEmail?: string;
    webhookEvents?: LinkEvent[];
    webhookFormat?: WebhookFormat;
    maxVisitsAction?: MaxVisitsAction;
};

/**
 * Body of `POST /v1/link`.
 *
 * @author Claude
 */
export type LinkInput = {
    url: string;
    slug?: string;
    captcha?: string;
    options?: LinkOptionsInput;
};

/**
 * Body of `POST /v1/link/{identifier}/report`.
 *
 * @author Claude
 */
export type ReportInput = {
    reason: string;
    email?: string;
    captcha?: string;
};

/**
 * Who vouched for a trusted link: the list of trusted domains, an access key or an administrator.
 *
 * @author Claude
 */
export type TrustSource = "domain" | "access_key" | "administrator";

/**
 * Link answered by the API. The API key and the webhook secret are only filled in the response creating it, and
 * the reason of its trust, the expiration date of the key and the reminder address in the responses to its owner or
 * the administrator. A link trusted before the API kept the reason has none.
 *
 * @author Claude
 */
export type Link = {
    id: string;
    url: string;
    slug: string;
    enabled: boolean;
    trusted: boolean;
    trustedBy: TrustSource | null;
    reported: boolean;
    createdAt: ApiDate;
    updatedAt: ApiDate | null;
    options: {
        visits: number;
        apiKey: string | null;
        apiKeyExpiresAt: ApiDate | null;
        expiresAt: ApiDate | null;
        maxVisits: number | null;
        passwordProtected: boolean;
        maxVisitsAction: MaxVisitsAction;
        webhook: {
            url: string;
            format: WebhookFormat;
            secret: string | null;
            enabled: boolean;
            events: LinkEvent[];
        } | null;
        mqtt: { url: string; topic: string; enabled: boolean; events: LinkEvent[] } | null;
        reminder: { email: string; confirmed: boolean } | null;
    };
};

/**
 * Management key described by `GET /v1/api-key`: how many links it manages, how many it may manage, the slug of the
 * latest one, `null` when it lost its last link meanwhile, and its expiration date.
 *
 * @author Claude
 */
export type ManagementKey = {
    links: number;
    maxLinks: number;
    latestSlug: string | null;
    expiresAt: ApiDate;
};

/**
 * Violation of one field, translated by the API.
 *
 * @author Claude
 */
type Violation = {
    code: string;
    message: string;
};

/**
 * Error body of the API, its message already translated from the `Accept-Language` header.
 *
 * @author Claude
 */
export type ApiError = {
    code: number;
    message: string;
    requestId?: string;
    errors?: Record<string, Violation[]>;
};

/**
 * ALTCHA challenge answered by `GET /v1/captcha`.
 *
 * @author Claude
 */
export type CaptchaChallenge = {
    salt: string;
    algorithm: string;
    challenge: string;
    maxnumber: number;
    signature: string;
};

/**
 * Latest trust request of a link, as `TrustRequestSummary` describes it in `server/openapi.yaml`.
 *
 * @author Claude
 */
export type TrustRequestSummary = {
    id: string;
    reason: string;
    status: "pending" | "accepted" | "rejected";
    reviewedAt: ApiDate | null;
    createdAt: ApiDate;
};

/**
 * Trust request with its link, as `GET /v1/trust-request` lists it to the administrators. `requestedUrl` is the target
 * address at the time of the request: once it changed, the request can only be rejected.
 *
 * @author Claude
 */
export type TrustRequest = TrustRequestSummary & {
    link: Link;
    requestedUrl: string;
};

/**
 * Report with its link, as `GET /v1/report` lists it to the administrators: sent by a visitor, or opened by the daily
 * Safe Browsing check, which leaves no address. `suspectedUrl` is the target address at the time of the report, which the
 * creator may have changed since, or null on an older report. `totalVisits` counts every visit the statistics keep of the
 * link, and is missing from the answer to a decision.
 *
 * @author Claude
 */
export type LinkReport = Omit<TrustRequest, "requestedUrl"> & {
    email: string | null;
    suspectedUrl: string | null;
    source: "visitor" | "safe_browsing";
    totalVisits?: number;
};

/**
 * What the administrator reviews: a trust request or a report.
 *
 * @author Claude
 */
export type ReviewItem = TrustRequest | LinkReport;

/**
 * Decision of an administrator on a report or on a trust request.
 *
 * @author Claude
 */
export type ReviewStatus = "accepted" | "rejected";

/**
 * State the administrator narrows the search of the links to, empty for every link.
 *
 * @author Claude
 */
export type LinkStateFilter = "" | "reported" | "disabled" | "expired" | "trusted" | "protected";

/**
 * Link answered by `GET /v1/link/{identifier}/manage`, with its latest trust request.
 *
 * @author Claude
 */
export type ManagedLink = Link & {
    trustRequest: TrustRequestSummary | null;
};

/**
 * One page of a list of the API, with the number of items on every page.
 *
 * @author Claude
 */
export type Page<T> = {
    items: T[];
    total: number;
    page: number;
    pageSize: number;
};

/**
 * Order of the links the search of the administrators answers, empty for the most recent first.
 *
 * @author Claude
 */
export type LinkSort = "" | "oldest" | "visits";

/**
 * Link found by the search of the administrators, with every visit the statistics keep of it: `options.visits` only
 * counts under a visit limit.
 *
 * @author Claude
 */
export type FoundLink = Link & { totalVisits: number };

/**
 * Page of links answered by the search of the administrators, `GET /v1/link`.
 *
 * @author Claude
 */
export type LinkPage = Page<FoundLink>;

/**
 * Field of a link `PATCH /v1/link/{identifier}` changes.
 *
 * @author Claude
 */
export type LinkField = "url" | "slug" | "password" | "expiresAt" | "maxVisits" | "reminderEmail";

/**
 * Number of days the statistics cover, today (UTC) included.
 *
 * @author Claude
 */
export type StatisticsDays = 7 | 30 | 90 | 365;

/**
 * Count of one value of a breakdown, such as a browser family.
 *
 * @author Claude
 */
export type StatisticsCount = {
    name: string;
    visits: number;
};

/**
 * Visits over a period, as `VisitStatistics` describes them in `server/openapi.yaml`: their total, their count on each
 * UTC day, the oldest first, and their breakdowns, the most visits first.
 *
 * @author Claude
 */
export type VisitStatistics = {
    total: number;
    daily: { date: string; visits: number }[];
    browsers: StatisticsCount[];
    operatingSystems: StatisticsCount[];
    devices: StatisticsCount[];
    referrers: {
        direct: number;
        external: number;
        hosts: { host: string; visits: number }[];
    };
};

/**
 * Days the statistics cover, as `StatisticsPeriod` describes them in `server/openapi.yaml`.
 *
 * @author Claude
 */
type StatisticsPeriod = {
    days: StatisticsDays;
    from: string;
    to: string;
};

/**
 * Statistics of a link, answered by `GET /v1/link/{identifier}/statistics`.
 *
 * @author Claude
 */
export type LinkStatistics = VisitStatistics & {
    period: StatisticsPeriod;
};

/**
 * Statistics of the instance, answered by `GET /v1/statistics` to the administrators.
 *
 * @author Claude
 */
export type InstanceStatistics = {
    period: StatisticsPeriod;
    links: {
        total: number;
        disabled: number;
        reported: number;
        trusted: number;
        created: number;
        createdDaily: { date: string; links: number }[];
    };
    pending: {
        reports: number;
        trustRequests: number;
    };
    visits: VisitStatistics;
    topLinks: { id: string; slug: string; visits: number }[];
};

/**
 * Features the administrator opens or closes for the whole instance.
 *
 * @author Claude
 */
export type InstanceFeatures = {
    linkCreation: boolean;
    webhooks: boolean;
    mqtt: boolean;
    expiration: boolean;
};

/**
 * Rules of the instance the website follows: the addresses of one submission, the length of a custom slug, how far
 * ahead a link may expire, the wrong passwords a link accepts from an address, how long the reports and the email
 * addresses of their authors are kept, how often a link may ask for trust and how long the request is kept, the
 * lifetime of the management keys, how long the visits are kept and how long a link stays without a visit, `0` for
 * ever.
 *
 * @author Claude
 */
export type InstanceLimits = {
    batchSize: number;
    slugMinLength: number;
    slugMaxLength: number;
    expirationDays: number;
    passwordFailures: number;
    reportEmailDays: number;
    reportDays: number;
    trustDelayDays: number;
    trustDays: number;
    keyValidityMonths: number;
    keyGraceDays: number;
    statisticsDays: number;
    unvisitedDays: number;
};

/**
 * Events the destinations of the operator can receive: those of the links, and the reports and trust requests that
 * only the operator receives.
 *
 * @author Claude
 */
export type OperatorEvent = LinkEvent | "link.reported" | "link.trust_requested";

/**
 * Umami analytics the website loads, as the administrator set them.
 *
 * @author Claude
 */
export type AnalyticsSettings = {
    enabled: boolean;
    endpoint: string;
    projectId: string;
    environment: string;
    respectDnt: boolean;
};

/**
 * Facts the legal documents state about who runs the instance, each empty until the administrator gives it: the
 * publisher, also responsible for the personal data, the address readers write to, the hosting company, the
 * country whose law governs the terms of use, as a code of two letters, and the city whose courts settle a dispute.
 *
 * @author Claude
 */
export type LegalSettings = {
    publisher: string;
    contact: string;
    host: string;
    country: string;
    jurisdiction: string;
};

/**
 * How much personal data the logs of the server mask: email and web addresses, web addresses alone, or neither. The
 * secrets stay masked in every case.
 *
 * @author Claude
 */
export type LogMasking = "full" | "partial" | "none";

/**
 * How the connection to the mail server is encrypted: STARTTLS when it offers it, STARTTLS always, or TLS from
 * the start.
 *
 * @author Claude
 */
export type SmtpTls = "optional" | "explicit" | "implicit";

/**
 * What the administrator declares about the personal data of the instance, hosted in Europe or processed under the GDPR,
 * and what the logs of the server hold of it.
 *
 * @author Claude
 */
export type PrivacySettings = {
    hostedInEurope: boolean;
    gdpr: boolean;
    fullIpAddresses: boolean;
    logMasking: LogMasking;
};

/**
 * Rate limits of the instance: requests per minute of each address, events per minute of each destination of a link,
 * `0` for no limit, link passwords checked per minute for each address, then wrong ones in 15 minutes from an address
 * on a link and on the link in all.
 *
 * @author Claude
 */
export type RateLimitSettings = {
    enabled: boolean;
    readApi: number;
    writeApi: number;
    webhook: number;
    passwordChecks: number;
    passwordFailures: number;
    linkPasswordFailures: number;
};

/**
 * Rules of the links the administrator sets: how many are created and checked over 24 hours, how their address is
 * checked, which domains they are trusted on, the length of their slug, the lifetime of their management key, what
 * their reports do, what their statistics keep and how long they stay without a visit.
 *
 * @author Claude
 */
export type LinkRuleSettings = {
    expirationDays: number;
    mqttTlsPortsOnly: boolean;
    maxLinksPerKey: number;
    randomSlugLength: number;
    reservedSlugs: string[];
    trustedDomains: string[];
    linkQuotas: {
        perClient: number;
        perBlock: number;
        perSite: number;
        perClientSite: number;
        checksPerClient: number;
        checksPerBlock: number;
        batchSize: number;
    };
    targetCheck: { enabled: boolean; acceptedStatuses: string[]; maxRedirects: number };
    customSlugs: { minLength: number; maxLength: number; reuse: boolean };
    managementKeys: { validityMonths: number; graceDays: number };
    reports: {
        clientDays: number;
        perClientDaily: number;
        lockingReports: number;
        trustedMax: number;
        lockOnThreat: boolean;
        freezeLinks: boolean;
        emailDays: number;
        retentionDays: number;
    };
    statistics: { retentionDays: number; referrerHosts: number };
    unvisitedLinks: { enabled: boolean; days: number };
};

/**
 * Tool an AI assistant calls through the MCP server of the API.
 *
 * @author Claude
 */
export type AssistantTool =
    | "create_link"
    | "check_slug"
    | "report_link"
    | "get_link"
    | "list_links"
    | "get_link_statistics"
    | "update_link"
    | "set_link_state"
    | "rotate_key"
    | "delete_link"
    | "create_links"
    | "inspect_link"
    | "get_qr_code"
    | "get_management_key"
    | "compare_statistics"
    | "attach_link"
    | "detach_link"
    | "regenerate_slug"
    | "regenerate_id"
    | "request_trust"
    | "test_webhook"
    | "test_mqtt"
    | "search_links"
    | "get_statistics"
    | "release_slug"
    | "list_reports"
    | "review_report"
    | "list_trust_requests"
    | "review_trust_request"
    | "list_access_keys"
    | "create_access_key"
    | "update_access_key"
    | "revoke_access_key"
    | "get_settings"
    | "update_settings"
    | "send_test_email";

/**
 * What the AI assistants may do: whether the MCP server answers, the tools it opens, and whether they create links
 * without the anti-robot check, up to a number a day.
 *
 * @author Claude
 */
export type McpSettings = {
    enabled: boolean;
    readOnly: boolean;
    tools: AssistantTool[];
    captchaFree: boolean;
    dailyLinks: number;
};

/**
 * Settings only the administrator reads, as `GET /v1/instance` answers them: each secret is replaced by whether one
 * is set.
 *
 * @author Claude
 */
export type InstanceAdminSettings = LinkRuleSettings & {
    frontendUrl: string;
    privateApi: { enabled: boolean; allowedOrigins: string[]; hasKey: boolean };
    safeBrowsing: { enabled: boolean; hasApiKey: boolean; blockWhenUnavailable: boolean; checksPerClient: number };
    rateLimits: RateLimitSettings;
    trustRequests: { delayDays: number; retentionDays: number };
    mcp: McpSettings;
    smtp: {
        enabled: boolean;
        host: string;
        port: number;
        tls: SmtpTls;
        username: string;
        hasPassword: boolean;
    };
    operatorWebhook: {
        enabled: boolean;
        url: string;
        format: WebhookFormat;
        events: OperatorEvent[];
        hasSecret: boolean;
    };
    operatorMqtt: {
        enabled: boolean;
        host: string;
        port: number;
        username: string;
        hasPassword: boolean;
        tls: boolean;
        tlsCaFile: string;
        topicPrefix: string;
        qos: number;
        retain: boolean;
        events: OperatorEvent[];
    };
};

/**
 * Settings of the instance as `PATCH /v1/instance` and `POST /v1/instance/setup` take them. A secret is `null` to keep
 * the one set, an empty string to remove it, or its new value.
 *
 * @author Claude
 */
export type InstanceSettingsInput = LinkRuleSettings & {
    frontendUrl: string;
    captcha: { enabled: boolean };
    privateApi: { enabled: boolean; allowedOrigins: string[]; key: string | null };
    safeBrowsing: { enabled: boolean; apiKey: string | null; blockWhenUnavailable: boolean; checksPerClient: number };
    rateLimits: RateLimitSettings;
    trustRequests: { delayDays: number; retentionDays: number };
    mcp: McpSettings;
    smtp: Omit<InstanceAdminSettings[ "smtp" ], "hasPassword"> & { password: string | null };
    operatorWebhook: Omit<InstanceAdminSettings[ "operatorWebhook" ], "hasSecret"> & { secret: string | null };
    operatorMqtt: Omit<InstanceAdminSettings[ "operatorMqtt" ], "hasPassword"> & { password: string | null };
    analytics: AnalyticsSettings;
    legal: LegalSettings;
    privacy: PrivacySettings;
};

/**
 * Whether the instance is set up, its version, its features, its public settings and what the credential of the
 * request unlocks, answered by `GET /v1/instance` and `PATCH /v1/instance`; `settings` only for the administrator.
 *
 * @author Claude
 */
export type Instance = {
    initialized: boolean;
    version: string;
    features: InstanceFeatures & { mcp: boolean };
    limits: InstanceLimits;
    captcha: { enabled: boolean };
    analytics: AnalyticsSettings;
    legal: LegalSettings;
    privacy: PrivacySettings;
    caller: { admin: boolean; capabilities: string[] };
    updatedAt: ApiDate | null;
    settings?: InstanceAdminSettings;
};

/**
 * Answer of `POST /v1/instance/setup`: the instance just set up and its first administrator API key, shown once.
 *
 * @author Claude
 */
export type InstanceSetup = Omit<Instance, "caller"> & { apiKey: string };

/**
 * Access key of the instance, as `GET /v1/access-key` lists it. `key` holds its clear value only in the answer that
 * created it, and `current` marks the key the request was sent with, which the API refuses to change.
 *
 * @author Claude
 */
export type AccessKey = {
    id: string;
    name: string;
    key: string | null;
    capabilities: string[];
    allowedOrigins: string[];
    assistantTools: AssistantTool[];
    active: boolean;
    createdAt: ApiDate;
    expiresAt: ApiDate | null;
    revokedAt: ApiDate | null;
    current: boolean;
};
