import * as m from "#lib/locales/messages.js";
import type { SettingPath } from "#lib/config/settings.js";

/**
 * Security level of the sensitive settings. The normal one is the defaults of a new instance.
 *
 * @author Claude
 */
export type SecurityLevel = "relaxed" | "normal" | "hardened";

/**
 * Security levels, from the most open to the strictest, each with who it suits.
 *
 * @author Claude
 */
export const SECURITY_LEVELS: { value: SecurityLevel; label: () => string; help: () => string }[] = [
    { value: "relaxed", label: m.settings_level_relaxed, help: m.settings_level_relaxed_help },
    { value: "normal", label: m.settings_level_normal, help: m.settings_level_normal_help },
    { value: "hardened", label: m.settings_level_hardened, help: m.settings_level_hardened_help }
];

/**
 * Setting a level fills, with its value at the relaxed and at the hardened levels. The normal one comes from
 * `DEFAULT_SETTINGS`.
 *
 * @author Claude
 */
type PresetSetting = { path: SettingPath; relaxed: unknown; hardened: unknown };

/**
 * Settings the levels fill, by row of the form. A level never deletes data nor strands a key already issued, so the
 * retention periods and the time left to replace an expired key are left out. It never opens a private network or a
 * slug given up either, so these protections stay on at every level.
 *
 * @author Claude
 */
export const SETTING_PRESETS = {
    captcha: [ { path: "captcha.enabled", relaxed: true, hardened: true } ],
    safeBrowsing: [
        { path: "safeBrowsing.blockWhenUnavailable", relaxed: false, hardened: true },
        { path: "safeBrowsing.checksPerClient", relaxed: 500, hardened: 100 }
    ],
    targetCheck: [
        { path: "targetCheck.enabled", relaxed: true, hardened: true },
        { path: "targetCheck.acceptedStatuses", relaxed: [ "200-299", "403", "429" ], hardened: [ "200-299" ] },
        { path: "targetCheck.maxRedirects", relaxed: 3, hardened: 0 }
    ],
    rateLimits: [
        { path: "rateLimits.enabled", relaxed: true, hardened: true },
        { path: "rateLimits.readApi", relaxed: 240, hardened: 30 },
        { path: "rateLimits.writeApi", relaxed: 60, hardened: 20 }
    ],
    passwords: [
        { path: "rateLimits.passwordFailures", relaxed: 20, hardened: 5 },
        { path: "rateLimits.linkPasswordFailures", relaxed: 200, hardened: 50 },
        { path: "rateLimits.passwordChecks", relaxed: 40, hardened: 10 }
    ],
    quotas: [
        { path: "linkQuotas.perClient", relaxed: 150, hardened: 15 },
        { path: "linkQuotas.perBlock", relaxed: 500, hardened: 50 },
        { path: "linkQuotas.perSite", relaxed: 50, hardened: 10 },
        { path: "linkQuotas.perClientSite", relaxed: 25, hardened: 5 },
        { path: "linkQuotas.checksPerClient", relaxed: 300, hardened: 30 },
        { path: "linkQuotas.checksPerBlock", relaxed: 1500, hardened: 150 },
        { path: "linkQuotas.batchSize", relaxed: 20, hardened: 5 }
    ],
    slugs: [
        { path: "randomSlugLength", relaxed: 6, hardened: 12 },
        { path: "customSlugs.reuse", relaxed: false, hardened: false }
    ],
    destinations: [
        { path: "rateLimits.webhook", relaxed: 120, hardened: 30 },
        { path: "mqttTlsPortsOnly", relaxed: true, hardened: true }
    ],
    keys: [
        { path: "maxLinksPerKey", relaxed: 250, hardened: 25 },
        { path: "managementKeys.validityMonths", relaxed: 12, hardened: 1 }
    ],
    reports: [
        { path: "reports.lockingReports", relaxed: 5, hardened: 2 },
        { path: "reports.perClientDaily", relaxed: 20, hardened: 5 },
        { path: "reports.lockOnThreat", relaxed: true, hardened: true },
        { path: "reports.freezeLinks", relaxed: false, hardened: true }
    ]
} satisfies Record<string, PresetSetting[]>;

/**
 * Row of the form a level fills.
 *
 * @author Claude
 */
export type PresetRow = keyof typeof SETTING_PRESETS;

/**
 * Title of each row a level fills, as the form shows it.
 *
 * @author Claude
 */
export const PRESET_TITLES: Record<PresetRow, () => string> = {
    captcha: m.settings_captcha,
    safeBrowsing: m.settings_safe_browsing,
    targetCheck: m.settings_target_check,
    rateLimits: m.settings_rate_limits,
    passwords: m.settings_passwords,
    quotas: m.settings_quotas,
    slugs: m.settings_custom_slugs,
    destinations: m.settings_destinations,
    keys: m.settings_keys,
    reports: m.settings_reports
};

/**
 * Every row a level fills, for the choice that sets them all at once.
 *
 * @author Claude
 */
export const PRESET_ROWS = Object.keys( SETTING_PRESETS ) as PresetRow[];
