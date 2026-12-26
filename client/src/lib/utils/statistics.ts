import * as m from "#lib/locales/messages.js";
import { formatNumber, isSingular } from "./format.js";

/**
 * Spells out a number of visits with its noun, such as "12 visits".
 *
 * @param count Number of visits.
 * @author Claude
 */
export const visitCount = ( count: number ): string => isSingular( count )
    ? m.statistics_visit_count_one( { count: formatNumber( count ) } )
    : m.statistics_visit_count_other( { count: formatNumber( count ) } );

/**
 * Rounds the shares of a list to whole percentages that still add up as the exact ones do: each is rounded down, then
 * the points left go to the shares that lost the most. Rounded on their own, three shares could add up to 101%.
 *
 * @param values Counts of the list.
 * @param total Count the shares are taken from.
 * @returns The shares, from 0 to 1, in the order of the counts.
 * @author Claude
 */
export const roundShares = ( values: number[], total: number ): number[] =>
{
    if ( total === 0 )
    {
        return values.map( () => 0 );
    }

    const exact = values.map( ( value ) => value * 100 / total );
    const points = exact.map( Math.floor );
    const target = Math.round( exact.reduce( ( sum, share ) => sum + share, 0 ) );
    const missing = target - points.reduce( ( sum, share ) => sum + share, 0 );

    exact
        .map( ( share, index ) => ( { index, lost: share - points[ index ] } ) )
        .sort( ( first, second ) => second.lost - first.lost )
        .slice( 0, missing )
        .forEach( ( { index } ) => points[ index ]++ );

    return points.map( ( share ) => share / 100 );
};

/**
 * Spells out a number of links with its noun, such as "3 links".
 *
 * @param count Number of links.
 * @author Claude
 */
export const linkCount = ( count: number ): string => isSingular( count )
    ? m.common_link_count_one( { count: formatNumber( count ) } )
    : m.common_link_count_other( { count: formatNumber( count ) } );
