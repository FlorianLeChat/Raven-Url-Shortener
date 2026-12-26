import { isLinkIdentifier } from "../../params.js";

const MAX_URL_LENGTH = 2048;
const SCHEME_PATTERN = /^https?:\/\//i;
const BARE_HOST_PATTERN = /^[^\s/:?#@]+\.[^\s/:?#@.]+(?::\d+)?(?:[/?#]\S*)?$/;
const BLANKS = /\s+/;
const TRAILING_PUNCTUATION = /[,;.]+$/;
const ADDRESS_MARK = /[/.]|:\d/;
const ANY_SCHEME_PATTERN = /^[a-z][a-z\d+.-]*:/i;
const HTTP_PROTOCOLS = [ "http:", "https:" ];

/**
 * Shortest and longest slug the API stores: the administrator only narrows them.
 *
 * @author Claude
 */
export const SLUG_LENGTH = { min: 1, max: 50 };

/**
 * Problems the address step detects before sending anything to the API.
 *
 * @author Claude
 */
export type AddressProblem = "empty" | "domain" | "scheme" | "invalid" | "slug";

/**
 * Tells whether a value is an absolute `http:` or `https:` address, the only ones allowed in an `href`.
 *
 * @param value Address typed by the reader or answered by the API.
 * @author Claude
 */
export const isHttpUrl = ( value: string ): boolean =>
{
    try
    {
        return HTTP_PROTOCOLS.includes( new URL( value ).protocol );
    }
    catch
    {
        return false;
    }
};

/**
 * Host of the page that led the reader to this one, for the statistics of a short link: never its path, and `null`
 * for a direct visit, a page of this site or a referrer that is not an `http:` or `https:` address. It reads
 * `document` and `location`, so it runs in the browser only.
 *
 * @author Claude
 */
export const readReferrerHost = (): string | null =>
{
    if ( !isHttpUrl( document.referrer ) )
    {
        return null;
    }

    const referrer = new URL( document.referrer );
    const isOwnSite = referrer.host === location.host;

    return isOwnSite ? null : referrer.hostname;
};

/**
 * Tells whether the API accepts a custom slug: its characters, then its length.
 *
 * @param slug Custom slug.
 * @param slugLength Lengths the instance accepts.
 * @author Claude
 */
export const isSlugAccepted = ( slug: string, slugLength: { min: number; max: number } ): boolean =>
    isLinkIdentifier( slug ) && slug.length >= slugLength.min && slug.length <= slugLength.max;

/**
 * Checks one address and its optional slug with the rules of the API that need no request.
 *
 * @param url Long address to shorten.
 * @param slug Custom slug, empty for a random one.
 * @param slugLength Lengths the instance accepts for a custom slug, those the API stores by default.
 * @returns The first problem found, or `null` when the row can be sent.
 * @author Claude
 */
export const findAddressProblem = (
    url: string,
    slug: string,
    slugLength: { min: number; max: number } = SLUG_LENGTH
): AddressProblem | null =>
{
    const address = url.trim();
    const hasScheme = SCHEME_PATTERN.test( address );

    if ( address === "" )
    {
        return "empty";
    }

    if ( !hasScheme )
    {
        return ANY_SCHEME_PATTERN.test( address ) ? "scheme" : "domain";
    }

    if ( !isHttpUrl( address ) || address.length > MAX_URL_LENGTH )
    {
        return "invalid";
    }

    const customSlug = slug.trim();

    if ( customSlug !== "" && !isSlugAccepted( customSlug, slugLength ) )
    {
        return "slug";
    }

    return null;
};

/**
 * Completes an address typed without its scheme, such as `example.org/page`, with `https://`. Anything else comes back
 * as it is: another scheme, or a word that is no host, stays for the reader to fix.
 *
 * @param value Address typed by the reader.
 * @author Claude
 */
export const completeScheme = ( value: string ): string =>
{
    const address = value.trim();

    return BARE_HOST_PATTERN.test( address ) ? `https://${ address }` : address;
};

/**
 * Splits a line into its addresses, apart from each other by a space, which no address holds. The plain words and the
 * punctuation around them are left out, so a sentence gives the addresses it holds. A line without any address stays
 * whole, for the reader to fix in one place.
 *
 * @param line Line of a text, without blanks around it.
 * @author Claude
 */
const splitLine = ( line: string ): string[] =>
{
    const words = line.split( BLANKS );

    if ( words.length === 1 )
    {
        return [ completeScheme( line ) ];
    }

    const addresses = words.map( ( word ) => completeScheme( word.replace( TRAILING_PUNCTUATION, "" ) ) );

    return addresses.some( isHttpUrl ) ? addresses.filter( ( word ) => ADDRESS_MARK.test( word ) ) : [ line ];
};

/**
 * Splits pasted text into its addresses, each with its scheme: one per line, or several on a line.
 *
 * @param text Text pasted or typed in the address field.
 * @author Claude
 */
export const splitAddresses = ( text: string ): string[] =>
    text.split( "\n" ).map( ( line ) => line.trim() ).filter( ( line ) => line !== "" ).flatMap( splitLine );

/**
 * Returns the host name of an address for compact displays, or the address itself when it cannot be parsed.
 *
 * @param value Address to shorten for display.
 * @author Claude
 */
export const hostOf = ( value: string ): string =>
{
    try
    {
        return new URL( value ).host;
    }
    catch
    {
        return value;
    }
};
