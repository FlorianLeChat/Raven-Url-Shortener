import * as m from "#lib/locales/messages.js";
import type { StatisticsDays } from "#lib/api/types.js";

/**
 * Periods the statistics offer, the shortest first, as the API accepts them.
 *
 * @author Claude
 */
export const STATISTICS_PERIODS: { days: StatisticsDays; label: () => string }[] = [
    { days: 7, label: m.statistics_period_week },
    { days: 30, label: m.statistics_period_month },
    { days: 90, label: m.statistics_period_quarter },
    { days: 365, label: m.statistics_period_year }
];

/**
 * Period the statistics open on.
 *
 * @author Claude
 */
export const DEFAULT_STATISTICS_DAYS: StatisticsDays = 30;

/**
 * Names of the browser families the API counts: brand names, the same in every language.
 *
 * @author Claude
 */
const BROWSER_NAMES: Partial<Record<string, string>> = {
    edge: "Edge",
    opera: "Opera",
    chrome: "Chrome",
    safari: "Safari",
    firefox: "Firefox",
    samsung: "Samsung Internet"
};

/**
 * Names of the operating system families the API counts: brand names, the same in every language.
 *
 * @author Claude
 */
const SYSTEM_NAMES: Partial<Record<string, string>> = {
    ios: "iOS",
    linux: "Linux",
    macos: "macOS",
    android: "Android",
    windows: "Windows",
    chromeos: "ChromeOS"
};

/**
 * Names of the kinds of device the API counts, translated.
 *
 * @author Claude
 */
const DEVICE_NAMES: Partial<Record<string, () => string>> = {
    bot: m.statistics_device_bot,
    mobile: m.statistics_device_mobile,
    tablet: m.statistics_device_tablet,
    desktop: m.statistics_device_desktop
};

/**
 * Names a browser family of the API, `other` and any family this site does not know yet as "Other".
 *
 * @param code Family as the API names it, such as `firefox`.
 * @author Claude
 */
export const browserName = ( code: string ): string => BROWSER_NAMES[ code ] ?? m.statistics_other();

/**
 * Names an operating system family of the API, `other` and any family this site does not know yet as "Other".
 *
 * @param code Family as the API names it, such as `macos`.
 * @author Claude
 */
export const systemName = ( code: string ): string => SYSTEM_NAMES[ code ] ?? m.statistics_other();

/**
 * Names a kind of device of the API, any kind this site does not know yet as "Other".
 *
 * @param code Kind as the API names it, such as `mobile`.
 * @author Claude
 */
export const deviceName = ( code: string ): string => DEVICE_NAMES[ code ]?.() ?? m.statistics_other();
