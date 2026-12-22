import type { Link } from "#lib/api/types.js";
import { server } from "./api-server.svelte.js";

/**
 * Key of the stored links, prefixed with the site name so it never meets the key of another site served from the
 * same origin. The links of a server the reader hosts are stored apart, under its address, so a management key is only
 * ever offered, and sent, to the server that issued it.
 *
 * @author Claude
 */
const storageKey = (): string => ( server.isOwn ? "raven:remembered-links" : `raven:remembered-links:${ server.apiUrl }` );

/**
 * Most links the browser keeps: the oldest one gives way to a new one beyond it.
 *
 * @author Claude
 */
const MAX_REMEMBERED = 20;

/**
 * A link its creator asked the browser to remember: its UUID, which never changes unless the creator replaces it, its
 * slug to name it and open it, and its API key.
 *
 * @author Claude
 */
export type RememberedLink = { id: string; slug: string; key: string };

/**
 * Whether a stored value has the shape of a remembered link, so a value another version of the site wrote, or one
 * edited by hand, is dropped rather than trusted.
 *
 * @param value Value read from the storage.
 * @author Claude
 */
const isRememberedLink = ( value: unknown ): value is RememberedLink =>
{
    const entry = value as Partial<Record<keyof RememberedLink, unknown>> | null;

    return typeof entry === "object" && entry !== null
        && typeof entry.id === "string" && typeof entry.slug === "string" && typeof entry.key === "string";
};

/**
 * Links and API keys the creators chose to remember on this device, offered again at the sign-in of the management
 * page. The keys stay in the local storage of the browser, unencrypted, until the reader forgets them: anyone using
 * the device can read them, which the sign-in says before the reader opts in. The administrator API key is never
 * kept, since it opens every link of the instance. A storage the browser refuses only loses the memory of the links.
 *
 * @author Claude
 */
class Remembered
{
    /** Remembered links, the most recent first. */
    links = $state<RememberedLink[]>( [] );

    /**
     * Reads the stored links. Call it from `onMount` only.
     */
    sync()
    {
        try
        {
            const stored: unknown = JSON.parse( localStorage.getItem( storageKey() ) ?? "[]" );

            this.links = Array.isArray( stored ) ? stored.filter( isRememberedLink ) : [];
        }
        catch
        {
            this.links = [];
        }
    }

    /**
     * Whether the browser remembers a link.
     *
     * @param id UUID of the link.
     */
    has( id: string ): boolean
    {
        return this.links.some( ( entry ) => entry.id === id );
    }

    /**
     * Remembers a link and the key that opened it, in front of the others.
     *
     * @param link Link the API answered.
     * @param key API key the API accepted for it.
     */
    remember( link: Link, key: string )
    {
        const others = this.links.filter( ( entry ) => entry.id !== link.id );

        this.#store( [ { id: link.id, slug: link.slug, key }, ...others ].slice( 0, MAX_REMEMBERED ) );
    }

    /**
     * Follows a change of a remembered link: a new slug, or the key it moved to. A link the browser does not
     * remember stays forgotten.
     *
     * @param previousId UUID of the link before the change, which a replacement of the UUID moves.
     * @param link Link the API answered.
     * @param key API key the link answers to now, or `null` when it kept its key.
     */
    follow( previousId: string, link: Link, key: string | null )
    {
        const moved = this.links.map( ( entry ) => ( entry.id === previousId
            ? { id: link.id, slug: link.slug, key: key ?? entry.key }
            : entry ) );

        if ( this.has( previousId ) )
        {
            this.#store( moved );
        }
    }

    /**
     * Follows the rotation of a key, for every remembered link that shares it.
     *
     * @param id UUID of the link the rotation went through, whose key is the former one.
     * @param key API key that replaces it.
     */
    followRotation( id: string, key: string )
    {
        const former = this.links.find( ( entry ) => entry.id === id )?.key;

        if ( former !== undefined )
        {
            this.replaceKey( former, key );
        }
    }

    /**
     * Replaces a key by another in every remembered link that has it.
     *
     * @param former API key that no longer works.
     * @param key API key that replaces it.
     */
    replaceKey( former: string, key: string )
    {
        this.#store( this.links.map( ( entry ) => ( entry.key === former ? { ...entry, key } : entry ) ) );
    }

    /**
     * Forgets a link, when the reader asks to or once it is deleted.
     *
     * @param id UUID of the link.
     */
    forget( id: string )
    {
        this.#store( this.links.filter( ( entry ) => entry.id !== id ) );
    }

    /**
     * Keeps the links in memory, then in the storage of the browser, or removes the storage once none is left.
     *
     * @param links Links to keep.
     */
    #store( links: RememberedLink[] )
    {
        this.links = links;

        try
        {
            if ( links.length > 0 )
            {
                localStorage.setItem( storageKey(), JSON.stringify( links ) );
            }
            else
            {
                localStorage.removeItem( storageKey() );
            }
        }
        catch
        {
            return;
        }
    }
}

/**
 * Links remembered on this device, shared by the management page.
 *
 * @author Claude
 */
export const remembered = new Remembered();
