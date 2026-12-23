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
 * Link answered by the API. The API key and the webhook secret are only filled in the response creating it, and
 * the expiration date of the key and the reminder address in the responses to its owner or the administrator.
 *
 * @author Claude
 */
export type Link = {
    id: string;
    url: string;
    slug: string;
    enabled: boolean;
    trusted: boolean;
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
 * Trust request with its link, as `GET /v1/trust-request` lists it to the administrators.
 *
 * @author Claude
 */
export type TrustRequest = TrustRequestSummary & {
    link: Link;
};

/**
 * Report with its link, as `GET /v1/report` lists it to the administrators: sent by a visitor, or opened by the daily
 * Safe Browsing check, which leaves no address.
 *
 * @author Claude
 */
export type LinkReport = TrustRequest & {
    email: string | null;
    source: "visitor" | "safe_browsing";
};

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
 * Page of links answered by the search of the administrators, `GET /v1/link`.
 *
 * @author Claude
 */
export type LinkPage = {
    items: Link[];
    total: number;
    page: number;
    pageSize: number;
};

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
 * Rate limits of the instance: requests per minute of each address, and events per minute of each destination of a
 * link, `0` for no limit.
 *
 * @author Claude
 */
export type RateLimitSettings = {
    enabled: boolean;
    readApi: number;
    writeApi: number;
    webhook: number;
};

/**
 * Settings only the administrator reads, as `GET /v1/instance` answers them: each secret is replaced by whether one
 * is set.
 *
 * @author Claude
 */
export type InstanceAdminSettings = {
    frontendUrl: string;
    mqttTlsPortsOnly: boolean;
    maxLinksPerKey: number;
    privateApi: { enabled: boolean; allowedOrigins: string[]; hasKey: boolean };
    safeBrowsing: { enabled: boolean; hasApiKey: boolean; blockWhenUnavailable: boolean };
    rateLimits: RateLimitSettings;
    smtp: {
        enabled: boolean;
        host: string;
        port: number;
        implicitTls: boolean;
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
export type InstanceSettingsInput = {
    frontendUrl: string;
    mqttTlsPortsOnly: boolean;
    maxLinksPerKey: number;
    captcha: { enabled: boolean };
    privateApi: { enabled: boolean; allowedOrigins: string[]; key: string | null };
    safeBrowsing: { enabled: boolean; apiKey: string | null; blockWhenUnavailable: boolean };
    rateLimits: RateLimitSettings;
    smtp: Omit<InstanceAdminSettings[ "smtp" ], "hasPassword"> & { password: string | null };
    operatorWebhook: Omit<InstanceAdminSettings[ "operatorWebhook" ], "hasSecret"> & { secret: string | null };
    operatorMqtt: Omit<InstanceAdminSettings[ "operatorMqtt" ], "hasPassword"> & { password: string | null };
    analytics: AnalyticsSettings;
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
    features: InstanceFeatures;
    captcha: { enabled: boolean };
    analytics: AnalyticsSettings;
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
    active: boolean;
    createdAt: ApiDate;
    expiresAt: ApiDate | null;
    revokedAt: ApiDate | null;
    current: boolean;
};
