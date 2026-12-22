const SCHEME_PATTERN = /^[a-z][a-z\d+.-]*:\/\//i;
const LOOPBACK_ADDRESS = /^(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?(?:\/|$)/i;
const LOOPBACK_HOSTS = [ "localhost", "127.0.0.1", "[::1]" ];
const HTTPS_SCHEME = /^https:\/\//;
const TRAILING_SLASHES = /\/+$/;
const ENCODED_SEPARATORS = /%(?:2F|3A|5B|5D)/g;

/**
 * Query parameter of a short link naming the server that holds it, absent when it is the server of this site.
 *
 * @author Claude
 */
export const SERVER_PARAMETER = "api";

/**
 * Why an address cannot be the one of a server: not a web address, or an `http:` one the browser would block as mixed
 * content.
 *
 * @author Claude
 */
export type ServerAddressProblem = "invalid" | "insecure";

/**
 * Outcome of reading the address of a server.
 *
 * @author Claude
 */
type ServerAddress = { ok: true; url: string } | { ok: false; error: ServerAddressProblem };

/**
 * Reads the address of a server, typed by the reader or carried by a short link, into the form every request starts
 * with: its scheme, its host and its path, without a trailing slash. A missing scheme is completed, with `http://` for
 * a server on the computer of the reader and `https://` for any other. Credentials, a query or a fragment are refused:
 * no address of an API carries them.
 *
 * @param value Address of the server.
 * @returns The address, or the reason of the refusal.
 * @author Claude
 */
export const readServerAddress = ( value: string ): ServerAddress =>
{
    const typed = value.trim();
    const defaultScheme = LOOPBACK_ADDRESS.test( typed ) ? "http://" : "https://";
    const address = SCHEME_PATTERN.test( typed ) ? typed : `${ defaultScheme }${ typed }`;

    if ( typed === "" || !URL.canParse( address ) )
    {
        return { ok: false, error: "invalid" };
    }

    const url = new URL( address );
    const isWebAddress = url.protocol === "https:" || url.protocol === "http:";
    const hasExtraParts = url.username !== "" || url.password !== "" || url.search !== "" || url.hash !== "";

    if ( !isWebAddress || hasExtraParts )
    {
        return { ok: false, error: "invalid" };
    }

    if ( url.protocol === "http:" && !LOOPBACK_HOSTS.includes( url.hostname ) )
    {
        return { ok: false, error: "insecure" };
    }

    return { ok: true, url: `${ url.origin }${ url.pathname }`.replace( TRAILING_SLASHES, "" ) };
};

/**
 * Name of a server shown to the reader and written in its short links: its address without `https://`.
 *
 * @param url Address of the server, as readServerAddress() gives it.
 * @author Claude
 */
export const serverName = ( url: string ): string => url.replace( HTTPS_SCHEME, "" );

/**
 * End of a short link held by another server than the one of this site. The separators a query allows stay readable.
 *
 * @param url Address of the server, as readServerAddress() gives it.
 * @author Claude
 */
export const serverQuery = ( url: string ): string =>
{
    const name = encodeURIComponent( serverName( url ) ).replace( ENCODED_SEPARATORS, decodeURIComponent );

    return `?${ SERVER_PARAMETER }=${ name }`;
};
