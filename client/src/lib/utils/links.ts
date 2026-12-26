import { resolve } from "$app/paths";
import { isLinkIdentifier } from "../../params.js";
import { server } from "#lib/state/api-server.svelte.js";
import { serverQuery, SERVER_PARAMETER } from "./api-server.js";

/**
 * Address of the redirection page, `<site>/redirect/`, like the previous site.
 *
 * @author Claude
 */
const redirectUrl = (): string => new URL( "redirect/", new URL( resolve( "/" ), location.origin ) ).href;

/**
 * End of the short links, after their slug: nothing for a link of the server of this site, the name of the server for
 * any other, so the link opens for visitors who never chose that server. Call it from the browser only.
 *
 * @author Claude
 */
export const shortUrlSuffix = (): string => ( server.isOwn ? "" : serverQuery( server.apiUrl ) );

/**
 * Short link of a slug, `<site>/redirect/<slug>`, with the server holding it when it is not the one of this site. It
 * reads `location`, so call it from the browser only.
 *
 * @param slug Slug of the link.
 * @author Claude
 */
export const shortUrl = ( slug: string ): string => `${ redirectUrl() }${ slug }${ shortUrlSuffix() }`;

/**
 * Short link prefix without its protocol, as shown before the slug field.
 *
 * @author Claude
 */
export const shortUrlPrefix = (): string => redirectUrl().replace( location.protocol + "//", "" );

/**
 * Tells whether an address is a short link of this site, whatever its scheme. It reads `location`, so call it from the
 * browser only.
 *
 * @param value Address typed by the reader.
 * @author Claude
 */
export const isOwnShortUrl = ( value: string ): boolean =>
{
    const address = value.trim().toLowerCase().replace( /^https?:\/\//, "" );

    return address.startsWith( shortUrlPrefix().toLowerCase() );
};

/**
 * Reads the identifier of a link from what the creator typed: the last segment of a short link, or the slug or
 * UUID itself.
 *
 * @param value Short link, slug or UUID.
 * @returns The identifier, or `null` when the value cannot name a link.
 * @author Claude
 */
export const readIdentifier = ( value: string ): string | null =>
{
    const typed = value.trim();
    let identifier: string;

    try
    {
        identifier = new URL( typed ).pathname.split( "/" ).filter( Boolean ).pop() ?? "";
    }
    catch
    {
        identifier = typed;
    }

    return isLinkIdentifier( identifier ) ? identifier : null;
};

/**
 * Tells whether a pasted short link names another server than the current one, which would receive a key it did not
 * issue. A link without a server belongs to the server of this site, but only when it leads to this site: the short
 * links of another website say nothing of their server.
 *
 * @param value Short link, slug or UUID the creator typed.
 * @returns The address of the other server, or `null` when nothing says the link is elsewhere.
 * @author Claude
 */
export const readOtherServer = ( value: string ): string | null =>
{
    const typed = value.trim();

    if ( !URL.canParse( typed ) )
    {
        return null;
    }

    const url = new URL( typed );
    const isNamed = url.searchParams.has( SERVER_PARAMETER );
    const holder = isNamed || url.origin === location.origin ? server.ofLink( url ) : null;

    return holder === null || holder === server.apiUrl ? null : holder;
};

/**
 * Reads the link a visitor reports: a slug, a UUID or a short link of this site. An address of another website names
 * no link of the current server, however its last segment reads, and neither does one whose server cannot be read.
 *
 * @param value Short link, slug or UUID the visitor typed.
 * @returns The identifier, or `null` when the value names no link of this site.
 * @author Claude
 */
export const readReportedLink = ( value: string ): string | null =>
{
    const typed = value.trim();
    const url = URL.canParse( typed ) ? new URL( typed ) : null;
    const isElsewhere = url !== null && url.origin !== location.origin;
    const hasUnknownServer = url !== null && url.searchParams.has( SERVER_PARAMETER ) && server.ofLink( url ) === null;

    return isElsewhere || hasUnknownServer ? null : readIdentifier( typed );
};

/**
 * Fragment of a redirection page that opens the report form over the warning, even for a link the visitor trusts.
 *
 * @author Claude
 */
export const REPORT_FRAGMENT = "#report";

/**
 * Address of the warning page of a short link with its report form open, for a link another server holds.
 *
 * @param value Short link naming its server (see readOtherServer()).
 * @author Claude
 */
export const reportPageUrl = ( value: string ): string =>
{
    const url = new URL( value.trim() );

    return `${ redirectUrl() }${ readIdentifier( value ) ?? "" }${ url.search }${ REPORT_FRAGMENT }`;
};
