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
 * Spells out a number of links with its noun, such as "3 links".
 *
 * @param count Number of links.
 * @author Claude
 */
export const linkCount = ( count: number ): string => isSingular( count )
    ? m.statistics_link_count_one( { count: formatNumber( count ) } )
    : m.statistics_link_count_other( { count: formatNumber( count ) } );
