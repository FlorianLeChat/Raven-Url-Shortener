import { toDateTimeInput } from "./format.js";

const DAY_IN_MS = 86_400_000;

/**
 * Shortest and longest life of a link the API accepts, in days from now.
 *
 * @author Claude
 */
const LIFE_IN_DAYS = { min: 1, max: 365 };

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
 * @author Claude
 */
export const isExpirationAccepted = ( time: number ): boolean =>
    time >= daysFromNow( LIFE_IN_DAYS.min ).getTime() && time <= daysFromNow( LIFE_IN_DAYS.max ).getTime();

/**
 * Earliest and latest expiration dates the API accepts, as `datetime-local` values.
 *
 * @author Claude
 */
export const expirationRange = (): { min: string; max: string } => ( {
    min: toDateTimeInput( daysFromNow( LIFE_IN_DAYS.min ) ),
    max: toDateTimeInput( daysFromNow( LIFE_IN_DAYS.max ) )
} );

/**
 * Expiration date a number of days from now, rounded up to the next hour, or down when that hour is past the longest
 * life the API accepts, as a `datetime-local` value.
 *
 * @param days Days from now.
 * @author Claude
 */
export const expirationIn = ( days: number ): string =>
{
    const date = daysFromNow( days );

    date.setHours( date.getHours() + 1, 0, 0, 0 );

    if ( date > daysFromNow( LIFE_IN_DAYS.max ) )
    {
        date.setHours( date.getHours() - 1 );
    }

    return toDateTimeInput( date );
};
