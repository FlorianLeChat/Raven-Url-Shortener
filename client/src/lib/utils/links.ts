import { resolve } from "$app/paths";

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
