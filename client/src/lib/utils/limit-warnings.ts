import { formatNumber } from "./format.js";
import * as m from "#lib/locales/messages.js";
import type { InstanceSettingsInput } from "#lib/api/types.js";

/**
 * Pair of limits that work against each other: the one at `path` gets the warning, which names the other one.
 *
 * @author Claude
 */
type LimitConflict = {
    path: string;
    value: number;
    other: number;
    name: () => string;
    isWrong: ( value: number, other: number ) => boolean;
    text: ( inputs: { name: string; limit: string } ) => string;
};

const isBelow = ( value: number, other: number ): boolean => value < other;
const isAbove = ( value: number, other: number ): boolean => value > other;

/**
 * Finds the limits the API accepts but another one defeats, such as fewer checks than links. The settings that are off
 * are left out, and so is a number being typed. A limit in several conflicts gets the first one.
 *
 * @param settings Settings the administrator edits.
 * @returns The warnings, keyed by the path of their setting.
 * @author Claude
 */
export const findLimitWarnings = ( settings: InstanceSettingsInput ): Record<string, string> =>
{
    const { mcp, linkQuotas: quotas, rateLimits, targetCheck, safeBrowsing } = settings;
    const links = { other: quotas.perClient, name: m.settings_quotas_client };
    const conflicts: LimitConflict[] = [
        { path: "linkQuotas.perBlock", value: quotas.perBlock, ...links, isWrong: isBelow, text: m.settings_warning_block },
        { path: "linkQuotas.perClientSite", value: quotas.perClientSite, ...links, isWrong: isAbove, text: m.settings_warning_unreached },
        {
            path: "linkQuotas.perClientSite",
            value: quotas.perClientSite,
            other: quotas.perSite,
            name: m.settings_quotas_site,
            isWrong: isAbove,
            text: m.settings_warning_unreached
        },
        {
            path: "linkQuotas.checksPerBlock",
            value: quotas.checksPerBlock,
            other: quotas.checksPerClient,
            name: m.settings_quotas_checks,
            isWrong: isBelow,
            text: m.settings_warning_block
        },
        { path: "linkQuotas.batchSize", value: quotas.batchSize, ...links, isWrong: isAbove, text: m.settings_warning_batch }
    ];

    if ( targetCheck.enabled )
    {
        conflicts.push(
            { path: "linkQuotas.checksPerClient", value: quotas.checksPerClient, ...links, isWrong: isBelow, text: m.settings_warning_checks },
            {
                path: "linkQuotas.checksPerBlock",
                value: quotas.checksPerBlock,
                other: quotas.perBlock,
                name: m.settings_quotas_block,
                isWrong: isBelow,
                text: m.settings_warning_checks
            }
        );
    }

    if ( safeBrowsing.enabled )
    {
        conflicts.push( {
            path: "safeBrowsing.checksPerClient",
            value: safeBrowsing.checksPerClient,
            ...links,
            isWrong: isBelow,
            text: m.settings_warning_checks
        } );
    }

    if ( rateLimits.enabled )
    {
        conflicts.push( {
            path: "linkQuotas.batchSize",
            value: quotas.batchSize,
            other: rateLimits.writeApi,
            name: m.settings_rate_limits_write,
            isWrong: isAbove,
            text: m.settings_warning_batch
        } );
    }

    if ( mcp.enabled && !mcp.readOnly && mcp.captchaFree )
    {
        conflicts.push( { path: "mcp.dailyLinks", value: mcp.dailyLinks, ...links, isWrong: isAbove, text: m.settings_warning_unreached } );
    }

    const warnings = conflicts
        .filter( ( { value, other, isWrong } ) => Number.isInteger( value ) && Number.isInteger( other ) && isWrong( value, other ) )
        .map( ( { path, other, name, text } ) => [ path, text( { name: name(), limit: formatNumber( other ) } ) ] as const );

    return Object.fromEntries( warnings.reverse() );
};
