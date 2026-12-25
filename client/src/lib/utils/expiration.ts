import * as m from "#lib/locales/messages.js";
import { formatDay, toDateTimeInput } from "./format.js";

const DAY_IN_MS = 86_400_000;

/**
 * Shortest life of a link the API accepts, in days from now.
 *
 * @author Claude
 */
const SHORTEST_LIFE = 1;

/**
 * Furthest expiration date the API accepts from anyone, in days from now. The administrator follows this limit alone,
 * and sets a nearer one for the others.
 *
 * @author Claude
 */
export const EXPIRATION_DAYS_MAX = 3_650;

/**
 * Date a number of days from now.
 *
 * @param days Days to add.
 * @author Claude
 */
const daysFromNow = ( days: number ): Date => new Date( Date.now() + days * DAY_IN_MS );

/**
 * Whether the API accepts an expiration date.
 *
 * @param time Date, in milliseconds since the Unix epoch.
 * @param longest Longest life the reader may give a link, in days.
 * @author Claude
 */
export const isExpirationAccepted = ( time: number, longest: number ): boolean =>
    time >= daysFromNow( SHORTEST_LIFE ).getTime() && time <= daysFromNow( longest ).getTime();

/**
 * Earliest and latest expiration dates the API accepts, as `datetime-local` values.
 *
 * @param longest Longest life the reader may give a link, in days.
 * @author Claude
 */
export const expirationRange = ( longest: number ): { min: string; max: string } => ( {
    min: toDateTimeInput( daysFromNow( SHORTEST_LIFE ) ),
    max: toDateTimeInput( daysFromNow( longest ) )
} );

/**
 * Line that says which expiration dates the API accepts, and in which time zone the field reads them.
 *
 * @param longest Longest life the reader may give a link, in days.
 * @author Claude
 */
export const describeExpirationRange = ( longest: number ): string => m.options_expiration_help( {
    date: formatDay( toDateTimeInput( daysFromNow( longest ) ).slice( 0, 10 ) ),
    timeZone: Intl.DateTimeFormat().resolvedOptions().timeZone
} );

/**
 * Expiration date a number of days from now, rounded up to the next hour, or down when that hour is past the longest
 * life the API accepts, as a `datetime-local` value.
 *
 * @param days Days from now.
 * @param longest Longest life the reader may give a link, in days.
 * @author Claude
 */
export const expirationIn = ( days: number, longest: number ): string =>
{
    const date = daysFromNow( days );

    date.setHours( date.getHours() + 1, 0, 0, 0 );

    if ( date > daysFromNow( longest ) )
    {
        date.setHours( date.getHours() - 1 );
    }

    return toDateTimeInput( date );
};
