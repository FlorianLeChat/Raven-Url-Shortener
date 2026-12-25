import type { Instance, ApiError, InstanceAdminSettings, InstanceSettingsInput } from "#lib/api/types.js";

/**
 * Secrets of the settings, and whether the instance holds one, as the administrator sees them: the API never sends
 * their value back.
 *
 * @author Claude
 */
export type SettingsSecrets = {
    privateApiKey: boolean;
    safeBrowsingKey: boolean;
    smtpPassword: boolean;
    webhookSecret: boolean;
    mqttPassword: boolean;
};

/**
 * Settings the administrator edits, built from what the API answered: every secret is `null`, which keeps it.
 *
 * @param instance Instance as the API answered it to the administrator.
 * @param settings Settings only the administrator reads.
 * @returns The editable settings.
 * @author Claude
 */
export const toSettingsInput = ( instance: Instance, settings: InstanceAdminSettings ): InstanceSettingsInput =>
{
    const { privateApi, safeBrowsing, smtp, operatorWebhook: webhook, operatorMqtt: mqtt } = settings;

    return {
        frontendUrl: settings.frontendUrl,
        expirationDays: settings.expirationDays,
        mqttTlsPortsOnly: settings.mqttTlsPortsOnly,
        maxLinksPerKey: settings.maxLinksPerKey,
        randomSlugLength: settings.randomSlugLength,
        reservedSlugs: [ ...settings.reservedSlugs ],
        trustedDomains: [ ...settings.trustedDomains ],
        linkQuotas: { ...settings.linkQuotas },
        targetCheck: { ...settings.targetCheck, acceptedStatuses: [ ...settings.targetCheck.acceptedStatuses ] },
        customSlugs: { ...settings.customSlugs },
        managementKeys: { ...settings.managementKeys },
        reports: { ...settings.reports },
        statistics: { ...settings.statistics },
        unvisitedLinks: { ...settings.unvisitedLinks },
        captcha: { ...instance.captcha },
        safeBrowsing: {
            enabled: safeBrowsing.enabled,
            apiKey: null,
            blockWhenUnavailable: safeBrowsing.blockWhenUnavailable,
            checksPerClient: safeBrowsing.checksPerClient
        },
        privateApi: { enabled: privateApi.enabled, allowedOrigins: [ ...privateApi.allowedOrigins ], key: null },
        rateLimits: { ...settings.rateLimits },
        trustRequests: { ...settings.trustRequests },
        smtp: {
            enabled: smtp.enabled,
            host: smtp.host,
            port: smtp.port,
            implicitTls: smtp.implicitTls,
            username: smtp.username,
            password: null
        },
        operatorWebhook: {
            enabled: webhook.enabled,
            url: webhook.url,
            format: webhook.format,
            events: [ ...webhook.events ],
            secret: null
        },
        operatorMqtt: {
            enabled: mqtt.enabled,
            host: mqtt.host,
            port: mqtt.port,
            username: mqtt.username,
            password: null,
            tls: mqtt.tls,
            tlsCaFile: mqtt.tlsCaFile,
            topicPrefix: mqtt.topicPrefix,
            qos: mqtt.qos,
            retain: mqtt.retain,
            events: [ ...mqtt.events ]
        },
        analytics: { ...instance.analytics },
        legal: { ...instance.legal }
    };
};

/**
 * Tells which secrets the instance holds.
 *
 * @param settings Settings only the administrator reads.
 * @author Claude
 */
export const readSecrets = ( settings: InstanceAdminSettings ): SettingsSecrets => ( {
    privateApiKey: settings.privateApi.hasKey,
    safeBrowsingKey: settings.safeBrowsing.hasApiKey,
    smtpPassword: settings.smtp.hasPassword,
    webhookSecret: settings.operatorWebhook.hasSecret,
    mqttPassword: settings.operatorMqtt.hasPassword
} );

/**
 * First message of each field the API refused, keyed by its path in the body (`smtp.username`).
 *
 * @param error Error body of the API.
 * @author Claude
 */
export const readFieldErrors = ( error: ApiError ): Record<string, string> =>
    Object.fromEntries(
        Object.entries( error.errors ?? {} )
            .filter( ( [ , violations ] ) => violations.length > 0 )
            .map( ( [ field, violations ] ) => [ field, violations[ 0 ].message ] )
    );

/**
 * Message of the first refusal of a field, or of one of its items (`privateApi.allowedOrigins[2]`).
 *
 * @param errors Messages keyed by the path of their field.
 * @param path Path of the field.
 * @author Claude
 */
export const findFieldError = ( errors: Record<string, string>, path: string ): string | undefined =>
    Object.entries( errors ).find( ( [ field ] ) => field === path || field.startsWith( `${ path }[` ) )?.[ 1 ];
