import type { ManageEntry } from "#lib/utils/history.js";
import { remembered } from "#lib/state/remembered.svelte.js";
import type { Link, LinkPage, ManagedLink } from "#lib/api/types.js";

/**
 * Who opens the management page: the creator of a link, with its API key, or the administrator of the instance,
 * with the administrator API key, who can open any link.
 *
 * @author Claude
 */
export type ManagerRole = "owner" | "admin";

/**
 * Tab of the administrator's screen: the search of the links, the statistics of the instance, its features or its keys.
 *
 * @author Claude
 */
export type AdminTab = "links" | "instance" | "settings" | "keys";

/**
 * Tab of a managed link: its overview and trust, its settings and actions, or its statistics.
 *
 * @author Claude
 */
export type LinkTab = "overview" | "settings" | "statistics";

/**
 * Session of the management page: the key the reader typed, the search of the administrator and the link opened.
 * The key lives in this object alone, never in the storage of the browser nor in the address, and the page forgets
 * it once the reader leaves it.
 *
 * @author Claude
 */
class Manager
{
    /** Who signed in, or `null` before the key is typed. */
    role = $state<ManagerRole | null>( null );

    /** API key of the link or administrator API key, sent with every request. */
    key = $state( "" );

    /** Last search of the administrator, kept while they open a link and come back. */
    query = $state( "" );

    /** Tab the administrator chose last, kept while they open a link and come back. */
    adminTab = $state<AdminTab>( "links" );

    /** Tab of a managed link chosen last, kept while the reader opens another link. */
    linkTab = $state<LinkTab>( "overview" );

    /** Page of links the last search of the administrator answered. */
    results = $state<LinkPage | null>( null );

    /** Link being managed, or `null` while the administrator searches for one. */
    link = $state<ManagedLink | null>( null );

    /** API key issued by the last rotation, shown once until the reader leaves the link. */
    issuedKey = $state<string | null>( null );

    /** Slug of the link deleted last, so the page can say which link is gone. */
    deletedSlug = $state<string | null>( null );

    /**
     * Search of the administrator, as the entry of the history that shows it.
     *
     * @author Claude
     */
    get searchEntry(): ManageEntry
    {
        return { query: this.query, page: this.results?.page ?? 1, link: false };
    }

    /**
     * Opens the management of a link, once the API accepted the key for it.
     *
     * @param role Who signed in.
     * @param key Key the API accepted.
     * @param link Link answered by the API.
     * @author Claude
     */
    open( role: ManagerRole, key: string, link: ManagedLink | null )
    {
        this.role = role;
        this.key = key;
        this.link = link;
        this.issuedKey = null;
        this.deletedSlug = null;
    }

    /**
     * Replaces the link with the answer of a change, which carries no trust request: the latest one is kept. A
     * rotation answers the new key, which the creator signs with from now on. A link remembered on this device
     * follows its new slug, UUID or key.
     *
     * @param link Link answered by the API.
     * @author Claude
     */
    update( link: Link )
    {
        const issuedKey = link.options.apiKey;
        const previousId = this.link?.id ?? link.id;

        this.link = { ...link, trustRequest: this.link?.trustRequest ?? null };

        if ( issuedKey !== null )
        {
            this.issuedKey = issuedKey;
            this.key = this.role === "owner" ? issuedKey : this.key;
        }

        remembered.follow( previousId, link, issuedKey );
    }

    /**
     * Closes the link after its deletion: the administrator goes back to the search, the creator to the sign-in,
     * since their key died with the link, which this device forgets if it remembered it.
     *
     * @author Claude
     */
    remove()
    {
        this.deletedSlug = this.link?.slug ?? null;

        if ( this.link !== null )
        {
            remembered.forget( this.link.id );
        }

        this.link = null;
        this.issuedKey = null;

        if ( this.role === "owner" )
        {
            this.role = null;
            this.key = "";
        }
    }

    /**
     * Leaves the link for the search of the administrator.
     *
     * @author Claude
     */
    close()
    {
        this.link = null;
        this.issuedKey = null;
        this.deletedSlug = null;
    }

    /**
     * Shows a link of the search as the API answered it after a quick action of its row.
     *
     * @param link Link the API answered.
     * @author Claude
     */
    updateResult( link: Link )
    {
        if ( this.results )
        {
            this.results.items = this.results.items.map( ( item ) => ( item.id === link.id ? link : item ) );
        }
    }

    /**
     * Drops a link deleted from its row of the search, from the page and from the count, and tells which one went
     * above the tabs. This device forgets it too if it remembered it.
     *
     * @param link Link deleted.
     * @author Claude
     */
    dropResult( link: Link )
    {
        if ( this.results )
        {
            this.results.items = this.results.items.filter( ( item ) => item.id !== link.id );
            this.results.total -= 1;
        }

        remembered.forget( link.id );
        this.deletedSlug = link.slug;
    }

    /**
     * Forgets the key and the link, back to the sign-in.
     *
     * @author Claude
     */
    signOut()
    {
        this.role = null;
        this.key = "";
        this.query = "";
        this.results = null;
        this.adminTab = "links";
        this.linkTab = "overview";
        this.close();
    }
}

/**
 * Session of the management page, shared by its components.
 *
 * @author Claude
 */
export const manager = new Manager();
