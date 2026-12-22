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
 * Link the visitor chose to trust. Its UUID recognizes it, since the creator of a link can replace its slug, and the
 * slug it had that day names it in the list of the trusted links. A choice stored before the slug was kept has none.
 *
 * @author Claude
 */
export type TrustedLink = { id: string; slug: string | null };

/**
 * Trust choices as stored: every link, or the trusted links.
 *
 * @author Claude
 */
type StoredTrust = { all: boolean; links: TrustedLink[] };

/**
 * Reads one stored link: the bare UUID an earlier version of the site wrote, or the UUID with its slug.
 *
 * @param value Value read from the storage.
 * @returns The link, or `null` for a value written by hand.
 * @author Claude
 */
const readTrustedLink = ( value: unknown ): TrustedLink | null =>
{
    if ( typeof value === "string" )
    {
        return { id: value, slug: null };
    }

    const entry = value as Partial<Record<keyof TrustedLink, unknown>> | null;

    if ( typeof entry !== "object" || typeof entry?.id !== "string" )
    {
        return null;
    }

    return { id: entry.id, slug: typeof entry.slug === "string" ? entry.slug : null };
};

/**
 * Reads the stored choices. A storage the browser refuses, or a value written by hand, reads as no trust. Call it from
 * the browser only.
 *
 * @author Claude
 */
export const readTrust = (): StoredTrust =>
{
    try
    {
        const stored = JSON.parse( localStorage.getItem( STORAGE_KEY ) ?? "{}" ) as Partial<Record<keyof StoredTrust, unknown>>;

        return {
            all: stored.all === true,
            links: Array.isArray( stored.links ) ? stored.links.map( readTrustedLink ).filter( ( link ) => link !== null ) : []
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

    return trust.all || trust.links.some( ( link ) => link.id === id );
};

/**
 * Stores the choices, or removes them once nothing is trusted. A storage the browser refuses only loses them: the
 * visitor is asked again next time.
 *
 * @param trust Choices to store.
 * @author Claude
 */
const storeTrust = ( trust: StoredTrust ): void =>
{
    try
    {
        if ( trust.all || trust.links.length > 0 )
        {
            localStorage.setItem( STORAGE_KEY, JSON.stringify( trust ) );
        }
        else
        {
            localStorage.removeItem( STORAGE_KEY );
        }
    }
    catch
    {
        return;
    }
};

/**
 * Remembers the choice of the visitor about the next visits. Asking again stores nothing.
 *
 * @param choice Choice made on the redirection page.
 * @param link Link being visited.
 * @author Claude
 */
export const rememberTrust = ( choice: TrustChoice, { id, slug }: { id: string; slug: string } ): void =>
{
    if ( choice === "once" )
    {
        return;
    }

    const trust = readTrust();
    const others = trust.links.filter( ( known ) => known.id !== id );

    storeTrust( choice === "all"
        ? { all: true, links: trust.links }
        : { all: trust.all, links: [ ...others, { id, slug } ].slice( -MAX_TRUSTED_LINKS ) } );
};

/**
 * Shows the warning page again for a link the visitor trusted.
 *
 * @param id UUID of the link.
 * @author Claude
 */
export const forgetTrust = ( id: string ): void =>
{
    const trust = readTrust();

    storeTrust( { ...trust, links: trust.links.filter( ( link ) => link.id !== id ) } );
};

/**
 * Shows the warning page again for every link the visitor did not trust on its own.
 *
 * @author Claude
 */
export const forgetTrustInAll = (): void => storeTrust( { ...readTrust(), all: false } );
