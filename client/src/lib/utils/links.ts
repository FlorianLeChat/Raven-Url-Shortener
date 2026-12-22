import { resolve } from "$app/paths";
import { isLinkIdentifier } from "../../params.js";

/**
 * Address of the redirection page a short link points to, `<site>/redirect/<slug>`, like the
 * previous site. It reads `location`, so call it from the browser only.
 *
 * @param slug Slug of the link; empty for the prefix alone.
 * @author Claude
 */
export const shortUrl = ( slug = "" ): string => new URL( `redirect/${ slug }`, new URL( resolve( "/" ), location.origin ) ).href;

/**
 * Short link prefix without its protocol, as shown before the slug field.
 *
 * @author Claude
 */
export const shortUrlPrefix = (): string => shortUrl().replace( location.protocol + "//", "" );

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
