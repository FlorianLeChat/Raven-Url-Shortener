import { untrack } from "svelte";
import { page } from "$app/state";
import { PUBLIC_API_URL } from "$app/env/public";
import { serverName, SERVER_PARAMETER, readServerAddress } from "#lib/utils/api-server.js";

/**
 * Key of the chosen server, prefixed with the site name so it never meets the key of another site served from the
 * same origin.
 *
 * @author Claude
 */
const STORAGE_KEY = "raven:server";

/**
 * Mark left in the tab by a change of server, so the page that loads again can say it happened.
 *
 * @author Claude
 */
const SWITCH_KEY = "raven:server-switched";

/**
 * Route of the redirection page, the only one that follows the server of a link rather than the choice of the reader.
 *
 * @author Claude
 */
const LINK_ROUTE = "/redirect/[identifier=identifier]";

/**
 * Address of a page, as `page.url` or a navigation gives it: only its query is read.
 *
 * @author Claude
 */
type PageAddress = { searchParams: Pick<URLSearchParams, "get"> };

/**
 * Raven API the site talks to: the one it was built with, or the one the reader hosts and chose on the server page,
 * kept in the local storage of the browser. A redirection page ignores that choice: its link names its own server, or
 * belongs to the server of the site, so a short link opens the same target for everyone.
 *
 * The choice is read once a page load and a change reloads the document, so no key, link or setting read from one
 * server is ever sent to another, even when another tab changes the choice meanwhile.
 *
 * @author Claude
 */
class Server
{
    /** Address the reader chose, `null` for the server of the site or until `sync()` runs. */
    chosen = $state<string | null>( null );

    /** Address shown by the interface. */
    url = $derived( this.chosen ?? PUBLIC_API_URL );

    /** Name of the server shown by the interface. */
    name = $derived( serverName( this.url ) );

    /** Choice read from the storage, `undefined` until something asks for it. */
    #stored: string | null | undefined;

    /**
     * Shows the stored choice. Call it from `onMount` only.
     */
    sync()
    {
        this.chosen = this.#read();
    }

    /**
     * Address of the server a page sends its requests to.
     *
     * @param routeId Route of the page.
     * @param url Address of the page.
     */
    addressFor( routeId: string | null, url: PageAddress ): string
    {
        return routeId === LINK_ROUTE ? this.ofLink( url ) ?? PUBLIC_API_URL : this.#read() ?? PUBLIC_API_URL;
    }

    /**
     * Address of the server holding the link a redirection page opens.
     *
     * @param url Address of the redirection page.
     * @returns The address, or `null` when the link names a server that cannot be used.
     */
    ofLink( url: PageAddress ): string | null
    {
        const named = url.searchParams.get( SERVER_PARAMETER );

        if ( named === null )
        {
            return PUBLIC_API_URL;
        }

        const address = readServerAddress( named );

        return address.ok ? address.url : null;
    }

    /**
     * Address every request of the current page starts with. Read it in the browser only. The page is not tracked, so
     * an effect that sends a request does not send it again each time the address of the page changes.
     */
    get apiUrl(): string
    {
        return untrack( () => this.addressFor( page.route.id, page.url ) );
    }

    /**
     * Whether the current page talks to the server of the site. Read it in the browser only.
     */
    get isOwn(): boolean
    {
        return this.apiUrl === PUBLIC_API_URL;
    }

    /**
     * Whether an address is the one of the server of the site.
     *
     * @param address Address of a server.
     */
    isSiteServer( address: string ): boolean
    {
        return address === PUBLIC_API_URL;
    }

    /**
     * Keeps the choice of the reader, then loads the page again. Choosing the server of the site forgets the choice.
     *
     * @param address Address of the server, or `null` for the server of the site.
     * @returns `false` when the browser refuses to keep the choice, which is then not applied.
     */
    choose( address: string | null ): boolean
    {
        try
        {
            if ( address === null || this.isSiteServer( address ) )
            {
                localStorage.removeItem( STORAGE_KEY );
            }
            else
            {
                localStorage.setItem( STORAGE_KEY, address );
            }

            sessionStorage.setItem( SWITCH_KEY, "1" );
        }
        catch
        {
            return false;
        }

        location.reload();

        return true;
    }

    /**
     * Tells once whether this page load follows a change of server. Call it from `onMount` only.
     */
    takeSwitch(): boolean
    {
        try
        {
            const isSwitched = sessionStorage.getItem( SWITCH_KEY ) !== null;

            sessionStorage.removeItem( SWITCH_KEY );

            return isSwitched;
        }
        catch
        {
            return false;
        }
    }

    /**
     * Reads the stored choice, checked again since anyone can edit the storage. A storage the browser refuses reads as
     * no choice.
     */
    #read(): string | null
    {
        if ( this.#stored === undefined )
        {
            this.#stored = null;

            try
            {
                const address = readServerAddress( localStorage.getItem( STORAGE_KEY ) ?? "" );

                this.#stored = address.ok && !this.isSiteServer( address.url ) ? address.url : null;
            }
            catch
            {
                return this.#stored;
            }
        }

        return this.#stored;
    }
}

/**
 * Server the site talks to, shared by every page and every request.
 *
 * @author Claude
 */
export const server = new Server();
