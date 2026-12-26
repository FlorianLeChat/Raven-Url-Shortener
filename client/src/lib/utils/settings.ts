import { DEFAULT_SETTINGS, type SettingPath } from "#lib/config/settings.js";
import { SECURITY_LEVELS, SETTING_PRESETS, type PresetRow, type SecurityLevel } from "#lib/config/presets.js";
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

/**
 * Settings of a new instance, as this one gets back to them: a secret it holds is removed (an empty string).
 *
 * @param secrets Secrets the instance holds.
 * @author Claude
 */
const defaultsFor = ( secrets: SettingsSecrets ): InstanceSettingsInput =>
{
    const { privateApi, safeBrowsing, smtp, operatorWebhook, operatorMqtt, ...others } = structuredClone( DEFAULT_SETTINGS );
    const removeIf = ( isHeld: boolean ): string | null => ( isHeld ? "" : null );

    return {
        ...others,
        privateApi: { ...privateApi, key: removeIf( secrets.privateApiKey ) },
        safeBrowsing: { ...safeBrowsing, apiKey: removeIf( secrets.safeBrowsingKey ) },
        smtp: { ...smtp, password: removeIf( secrets.smtpPassword ) },
        operatorWebhook: { ...operatorWebhook, secret: removeIf( secrets.webhookSecret ) },
        operatorMqtt: { ...operatorMqtt, password: removeIf( secrets.mqttPassword ) }
    };
};

/**
 * Reads a setting or a group of them.
 *
 * @param settings Settings to read.
 * @param path Path of the setting.
 * @author Claude
 */
const readSetting = ( settings: InstanceSettingsInput, path: SettingPath ): unknown =>
    path.split( "." ).reduce<unknown>( ( value, name ) => ( value as Record<string, unknown> )[ name ], settings );

/**
 * Tells whether a setting has its default value. The order of a list does not matter.
 *
 * @param value Value of the setting, or of a group of them.
 * @param initial Its default.
 * @author Claude
 */
const isSameSetting = ( value: unknown, initial: unknown ): boolean =>
{
    if ( Array.isArray( value ) && Array.isArray( initial ) )
    {
        return JSON.stringify( [ ...value ].sort() ) === JSON.stringify( [ ...initial ].sort() );
    }

    if ( typeof initial === "object" && initial !== null )
    {
        return Object.entries( initial ).every( ( [ name, item ] ) => isSameSetting( ( value as Record<string, unknown> )[ name ], item ) );
    }

    return value === initial;
};

/**
 * Tells whether settings are all at their defaults, the secrets among them removed or never set.
 *
 * @param settings Settings the administrator edits.
 * @param secrets Secrets the instance holds.
 * @param paths Paths of the settings to compare.
 * @author Claude
 */
export const areDefaults = ( settings: InstanceSettingsInput, secrets: SettingsSecrets, paths: SettingPath[] ): boolean =>
{
    const defaults = defaultsFor( secrets );

    return paths.every( ( path ) => isSameSetting( readSetting( settings, path ), readSetting( defaults, path ) ) );
};

/**
 * Writes a setting or a group of them in place. The names of a group keep their order, since the changes are told by
 * comparing the settings as text.
 *
 * @param settings Settings to change.
 * @param path Path of the setting.
 * @param value New value.
 * @author Claude
 */
const writeSetting = ( settings: InstanceSettingsInput, path: SettingPath, value: unknown ): void =>
{
    const target = settings as unknown as Record<string, unknown>;
    const [ group, name ] = path.split( "." );
    const isGroup = typeof value === "object" && value !== null && !Array.isArray( value );

    if ( name !== undefined )
    {
        target[ group ] = { ...target[ group ] as object, [ name ]: value };
    }
    else
    {
        target[ group ] = isGroup ? { ...target[ group ] as object, ...value } : value;
    }
};

/**
 * Puts settings back to their defaults and leaves the others alone.
 *
 * @param settings Settings the administrator edits.
 * @param secrets Secrets the instance holds.
 * @param paths Paths of the settings to put back.
 * @returns A copy of the settings.
 * @author Claude
 */
export const restoreDefaults = (
    settings: InstanceSettingsInput,
    secrets: SettingsSecrets,
    paths: SettingPath[]
): InstanceSettingsInput =>
{
    const defaults = defaultsFor( secrets );
    const restored = structuredClone( settings );

    for ( const path of paths )
    {
        writeSetting( restored, path, readSetting( defaults, path ) );
    }

    return restored;
};

/**
 * Tells whether saving settings would remove a secret that others keep.
 *
 * @param before Settings before a change.
 * @param after Settings after it.
 * @author Claude
 */
export const removesSecret = ( before: InstanceSettingsInput, after: InstanceSettingsInput ): boolean =>
{
    const read = ( { privateApi, safeBrowsing, smtp, operatorWebhook, operatorMqtt }: InstanceSettingsInput ) =>
        [ privateApi.key, safeBrowsing.apiKey, smtp.password, operatorWebhook.secret, operatorMqtt.password ];
    const former = read( before );

    return read( after ).some( ( secret, index ) => secret === "" && former[ index ] !== "" );
};

/**
 * Lists the settings a level fills, with their values.
 *
 * @param rows Rows of the form.
 * @param level Security level.
 * @author Claude
 */
const presetValues = ( rows: PresetRow[], level: SecurityLevel ): { path: SettingPath; value: unknown }[] =>
    rows.flatMap( ( row ) => SETTING_PRESETS[ row ].map( ( setting ) => ( {
        path: setting.path,
        value: level === "normal" ? readSetting( DEFAULT_SETTINGS, setting.path ) : setting[ level ]
    } ) ) );

/**
 * Finds the security level rows of the form are at, or `null` when their values are custom.
 *
 * @param settings Settings the administrator edits.
 * @param rows Rows of the form.
 * @author Claude
 */
export const findLevel = ( settings: InstanceSettingsInput, rows: PresetRow[] ): SecurityLevel | null =>
    SECURITY_LEVELS.find( ( level ) => presetValues( rows, level.value )
        .every( ( { path, value } ) => isSameSetting( readSetting( settings, path ), value ) ) )?.value ?? null;

/**
 * Sets rows of the form to a security level and leaves the other settings alone.
 *
 * @param settings Settings the administrator edits.
 * @param rows Rows of the form.
 * @param level Security level.
 * @returns A copy of the settings.
 * @author Claude
 */
export const applyLevel = ( settings: InstanceSettingsInput, rows: PresetRow[], level: SecurityLevel ): InstanceSettingsInput =>
{
    const changed = structuredClone( settings );

    for ( const { path, value } of presetValues( rows, level ) )
    {
        writeSetting( changed, path, structuredClone( value ) );
    }

    return changed;
};
