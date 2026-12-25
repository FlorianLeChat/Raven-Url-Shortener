import type { ApiDate } from "#lib/api/types.js";
import { getLocale, type Locale } from "#lib/locales/runtime.js";

const MICROSECONDS = /\.\d+$/;

/**
 * Region each language of the site formats its dates and numbers in. The service is hosted in Europe, so English
 * puts the day before the month on a 24-hour clock ("6 Dec 2026, 18:00") instead of the American "Dec 6, 2026,
 * 6:00 PM" a bare "en" gives.
 *
 * @author Claude
 */
const FORMAT_REGIONS: Record<Locale, string> = { en: "en-GB", fr: "fr-FR" };

/**
 * Names a country in the reader's language.
 *
 * @param code ISO 3166-1 code of two capital letters.
 * @returns The name, such as "Allemagne", or the code when the browser does not know it.
 * @author Claude
 */
export const formatCountry = ( code: string ): string =>
    new Intl.DisplayNames( formatLocale(), { type: "region" } ).of( code ) ?? code;

/**
 * A date and its time at minute precision, as every date and time of the site shows them.
 *
 * @author Claude
 */
const DATE_TIME: Intl.DateTimeFormatOptions = { dateStyle: "medium", timeStyle: "short" };

/**
 * Tag of the reader's language with the region its dates and numbers follow.
 *
 * @author Claude
 */
const formatLocale = (): string => FORMAT_REGIONS[ getLocale() ];

/**
 * Writes a date as the local `YYYY-MM-DDTHH:mm` value a `datetime-local` field expects.
 *
 * @param date Date to write.
 * @author Claude
 */
export const toDateTimeInput = ( date: Date ): string =>
{
    const pad = ( value: number ) => String( value ).padStart( 2, "0" );
    const day = `${ date.getFullYear() }-${ pad( date.getMonth() + 1 ) }-${ pad( date.getDate() ) }`;

    return `${ day }T${ pad( date.getHours() ) }:${ pad( date.getMinutes() ) }`;
};

/**
 * Reads a date of the API as the instant of its wall time in UTC. The API sends the wall time of its own time zone:
 * printed as UTC, it shows unchanged, and compared with the clock of the reader, it is off by that time zone at most.
 *
 * @param value Date serialized by the PHP back-end.
 * @returns The date, its wall time read as UTC.
 * @author Claude
 */
export const readApiDate = ( value: ApiDate ): Date =>
    new Date( `${ value.date.replace( " ", "T" ).replace( MICROSECONDS, "" ) }Z` );

/**
 * Formats a date of the API in the reader's locale, its wall time unchanged (see `readApiDate()`).
 *
 * @param value Date serialized by the PHP back-end.
 * @returns The date and time, such as "6 janv. 2027, 18:00".
 * @author Claude
 */
export const formatApiDate = ( value: ApiDate ): string => formatWallTime( readApiDate( value ) );

/**
 * Formats a date `readApiDate()` read, or one computed from it, with the wall time of the API.
 *
 * @param date Date holding the wall time of the API as UTC.
 * @returns The date and time, such as "6 Jan 2027, 18:00".
 * @author Claude
 */
export const formatWallTime = ( date: Date ): string =>
    new Intl.DateTimeFormat( formatLocale(), { ...DATE_TIME, timeZone: "UTC" } ).format( date );

/**
 * Writes a duration in the language of the site, its unit in full: "3 months", "1 day".
 *
 * @param count Number of units.
 * @param unit Unit counted.
 * @author Claude
 */
export const formatDuration = ( count: number, unit: "day" | "month" ): string =>
    new Intl.NumberFormat( formatLocale(), { style: "unit", unit, unitDisplay: "long" } ).format( count );

/**
 * Formats a date and time the reader typed, in their locale and their own time zone.
 *
 * @param value Local date and time, as a `datetime-local` field gives it, such as "2027-01-06T18:00".
 * @param dateStyle `full` spells out the weekday and the month, such as "Wednesday, 6 January 2027 at 18:00".
 * @returns The date and time, such as "6 Jan 2027, 18:00".
 * @author Claude
 */
export const formatLocalDateTime = ( value: string, dateStyle: "medium" | "full" = "medium" ): string =>
    new Intl.DateTimeFormat( formatLocale(), { ...DATE_TIME, dateStyle } ).format( new Date( value ) );

/**
 * Formats a calendar day in the reader's locale. The day is read and printed as UTC, so no time zone moves
 * it to the day before or after.
 *
 * @param value Day as an ISO date, such as "2026-12-06".
 * @returns The day spelled out, such as "6 décembre 2026".
 * @author Claude
 */
export const formatDay = ( value: string ): string =>
    new Intl.DateTimeFormat( formatLocale(), { dateStyle: "long", timeZone: "UTC" } ).format( new Date( value ) );

/**
 * Formats a calendar day in a few characters, for the axis of a chart, read and printed as UTC as formatDay() does.
 *
 * @param value Day as an ISO date, such as "2026-12-06".
 * @returns The day and its short month, such as "6 Dec".
 * @author Claude
 */
export const formatShortDay = ( value: string ): string =>
    new Intl.DateTimeFormat( formatLocale(), { day: "numeric", month: "short", timeZone: "UTC" } ).format( new Date( value ) );

/**
 * Formats a share as a whole percentage in the reader's locale, such as "48 %" in French.
 *
 * @param value Share, from 0 to 1.
 * @author Claude
 */
export const formatPercent = ( value: number ): string =>
    new Intl.NumberFormat( formatLocale(), { style: "percent", maximumFractionDigits: 0 } ).format( value );

/**
 * Formats a whole number with the separators of the reader's locale.
 *
 * @param value Number to print.
 * @author Claude
 */
export const formatNumber = ( value: number ): string => new Intl.NumberFormat( formatLocale() ).format( value );

/**
 * Tells whether a count takes the singular form in the reader's locale, to pick between the `_one`
 * and `_other` messages of a counted noun.
 *
 * @param count Number of items.
 * @author Claude
 */
export const isSingular = ( count: number ): boolean => new Intl.PluralRules( getLocale() ).select( count ) === "one";
