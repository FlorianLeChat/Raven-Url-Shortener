import { resolve } from "$app/paths";
import { manager } from "./manager.svelte.js";
import * as m from "#lib/locales/messages.js";
import type { OnNavigate } from "$app/navigation";
import { shortener } from "./shortener.svelte.js";

/**
 * Routes of the pages a reader consults in the middle of something else: the legal documents and the help page.
 *
 * @author Claude
 */
const READING_ROUTES = [ "/legal", "/terms", "/privacy", "/help" ];

/**
 * Route of the redirection page of a short link.
 *
 * @author Claude
 */
const REDIRECT_ROUTE = "/redirect/[identifier=identifier]";

/**
 * Link back to a task: its address and its text, which names the task.
 *
 * @author Claude
 */
export type WayBack = { href: string; label: string };

/**
 * Task the reader left to consult a legal document or the help page, so these pages can lead back to it. It lives in
 * memory, as the shortener and the management session do: a page loaded again has nothing to return to.
 *
 * @author Claude
 */
class WayBackState
{
    /** Route and address of the last page seen before the reading pages, `null` when a reading page came first. */
    #origin = $state.raw<{ route: string | null; href: string } | null>( null );

    /**
     * Link back to the task left, or `null` when nothing waits there: a shortener without an address, a management
     * page nobody signed in to, or a page that is no task, such as the home page.
     */
    link = $derived.by( (): WayBack | null =>
    {
        const route = this.#origin?.route;

        if ( route === "/shorten" )
        {
            return this.#toShortener();
        }

        if ( route === "/manage" && manager.role !== null )
        {
            const { link } = manager;
            const href = link === null ? resolve( "/manage" ) : resolve( `/manage?link=${ encodeURIComponent( link.slug ) }` );

            return { href, label: m.way_back_manage() };
        }

        if ( this.#origin !== null && route === REDIRECT_ROUTE )
        {
            return { href: this.#origin.href, label: m.way_back_redirect() };
        }

        return null;
    } );

    /**
     * Remembers the page left for a reading page. Going from one reading page to another keeps the task. Call it before
     * the next page renders, so the link is there from its first frame.
     *
     * @param navigation Navigation about to complete.
     */
    follow( { from, to }: OnNavigate )
    {
        const isReading = READING_ROUTES.includes( from?.route.id ?? "" );
        const opensReading = READING_ROUTES.includes( to?.route.id ?? "" );

        if ( from !== null && opensReading && !isReading )
        {
            this.#origin = { route: from.route.id, href: from.url.href };
        }
    }

    /**
     * Builds the link back to the shortener, named after what waits there.
     */
    #toShortener(): WayBack | null
    {
        const href = resolve( "/shorten" );

        if ( shortener.step === "results" )
        {
            return { href, label: m.way_back_results() };
        }

        const hasAddresses = shortener.rows.length > 0 || shortener.draft.trim() !== "";

        return hasAddresses ? { href, label: m.way_back_shorten() } : null;
    }
}

/**
 * Shared way back to the task left.
 *
 * @author Claude
 */
export const wayBack = new WayBackState();
