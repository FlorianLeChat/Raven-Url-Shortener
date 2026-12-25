import * as m from "#lib/locales/messages.js";
import { access } from "#lib/state/access.svelte.js";
import { formatDuration } from "#lib/utils/format.js";

/**
 * Line under the addresses that says how a custom slug is written, with the lengths this instance accepts.
 *
 * @author Claude
 */
export const slugHint = (): string =>
{
    const { min, max } = access.slugLength;

    return min > 1 ? m.addresses_hint_slug_range( { min, max } ) : m.addresses_hint_slug( { max } );
};

/**
 * What to fix in a custom slug the API would refuse, with the lengths this instance accepts.
 *
 * @author Claude
 */
export const describeSlugProblem = (): string =>
{
    const { min, max } = access.slugLength;

    return min > 1 ? m.addresses_problem_slug_range( { min, max } ) : m.addresses_problem_slug( { max } );
};

/**
 * How long a management key is valid on this instance, such as "3 months".
 *
 * @author Claude
 */
export const keyValidity = (): string => formatDuration( access.limits.keyValidityMonths, "month" );

/**
 * How long an expired management key can still be replaced on this instance, such as "30 days".
 *
 * @author Claude
 */
export const keyGrace = (): string => formatDuration( access.limits.keyGraceDays, "day" );

/**
 * How long this instance keeps the email address of a reporter after the review, such as "30 days".
 *
 * @author Claude
 */
export const reportEmailRetention = (): string => formatDuration( access.limits.reportEmailDays, "day" );

/**
 * How long this instance keeps a reviewed report, such as "365 days".
 *
 * @author Claude
 */
export const reportRetention = (): string => formatDuration( access.limits.reportDays, "day" );

/**
 * How long a link waits between two trust requests on this instance, such as "30 days".
 *
 * @author Claude
 */
export const trustDelay = (): string => formatDuration( access.limits.trustDelayDays, "day" );

/**
 * How long this instance keeps a reviewed trust request, such as "365 days".
 *
 * @author Claude
 */
export const trustRetention = (): string => formatDuration( access.limits.trustDays, "day" );

/**
 * How long this instance keeps the visits of the links, such as "365 days".
 *
 * @author Claude
 */
export const statisticsRetention = (): string => formatDuration( access.limits.statisticsDays, "day" );

/**
 * How long this instance keeps a link nobody visits, such as "365 days".
 *
 * @returns The duration, or `null` when the instance never deletes such a link.
 * @author Claude
 */
export const unvisitedRetention = (): string | null =>
    ( access.limits.unvisitedDays > 0 ? formatDuration( access.limits.unvisitedDays, "day" ) : null );
