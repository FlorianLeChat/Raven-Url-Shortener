/**
 * Key of the trust choices kept in the browser, prefixed with the site name like the theme and the consent.
 *
 * @author Claude
 */
const STORAGE_KEY = "raven:trust";

/**
 * Most links the browser remembers as trusted; the oldest one is forgotten first, so the list never grows without end.
 *
 * @author Claude
 */
const MAX_TRUSTED_LINKS = 500;

/**
 * What the visitor chose on the redirection page: to be asked again, to skip the page for this link, or for every
 * link.
 *
 * @author Claude
 */
export type TrustChoice = "once" | "link" | "all";

/**
 * Trust choices as stored: every link, or the UUIDs of the trusted links. The UUID is kept rather than the slug,
 * which the creator of a link can replace.
 *
 * @author Claude
 */
type StoredTrust = { all: boolean; links: string[] };

/**
 * Reads the stored choices. A storage the browser refuses, or a value written by hand, reads as no trust.
 *
 * @author Claude
 */
const readTrust = (): StoredTrust =>
{
    try
    {
        const stored = JSON.parse( localStorage.getItem( STORAGE_KEY ) ?? "{}" ) as Partial<StoredTrust>;

        return {
            all: stored.all === true,
            links: Array.isArray( stored.links ) ? stored.links.filter( ( id ) => typeof id === "string" ) : []
        };
    }
    catch
    {
        return { all: false, links: [] };
    }
};

/**
 * Tells whether the visitor chose to skip the redirection page for this link. Call it from the browser only.
 *
 * @param id UUID of the link.
 * @author Claude
 */
export const isTrustedByVisitor = ( id: string ): boolean =>
{
    const trust = readTrust();

    return trust.all || trust.links.includes( id );
};

/**
 * Remembers the choice of the visitor about the next visits. Asking again stores nothing. A storage the browser
 * refuses only loses the choice: the visitor is asked again next time.
 *
 * @param choice Choice made on the redirection page.
 * @param id UUID of the link being visited.
 * @author Claude
 */
export const rememberTrust = ( choice: TrustChoice, id: string ): void =>
{
    if ( choice === "once" )
    {
        return;
    }

    const trust = readTrust();
    const links = [ ...trust.links.filter( ( known ) => known !== id ), id ].slice( -MAX_TRUSTED_LINKS );
    const stored: StoredTrust = choice === "all" ? { all: true, links: trust.links } : { all: trust.all, links };

    try
    {
        localStorage.setItem( STORAGE_KEY, JSON.stringify( stored ) );
    }
    catch
    {
        return;
    }
};
