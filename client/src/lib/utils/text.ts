const ACCENTS = /\p{Diacritic}/gu;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+$/;

/**
 * Tells whether a text reads as an email address: a local part and a domain. The API checks it further.
 *
 * @param text Text typed by the reader.
 * @author Claude
 */
export const isEmail = ( text: string ): boolean => EMAIL_PATTERN.test( text.trim() );

/**
 * Writes a text the way a search compares it: trimmed, in lower case and without its accents, so "reglages" finds
 * "Réglages".
 *
 * @param text Text to compare.
 * @author Claude
 */
export const normalize = ( text: string ): string => text.trim().normalize( "NFD" ).replace( ACCENTS, "" ).toLowerCase();
