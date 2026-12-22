import { resolve } from "$app/paths";
import type { PageLoad } from "./$types";
import { redirect } from "@sveltejs/kit";
import { SERVER_PARAMETER } from "#lib/utils/api-server.js";

/**
 * Bare short links of the Next.js site, `<site>/<uuid or slug>`, are not prerendered: the static host answers them
 * with the fallback page, which runs this load in the browser.
 *
 * @author Claude
 */
export const prerender = false;

/**
 * Rendered in the browser only: the fallback page carries no server render to hydrate.
 *
 * @author Claude
 */
export const ssr = false;

/**
 * Sends a bare short link to its redirection page, so the links shared before `/redirect/` keep working. A page of
 * the site with the same name, such as `/legal`, wins over this route. The server the link names follows it.
 *
 * @author Claude
 */
export const load: PageLoad = ( { url, params } ) =>
{
    const named = url.searchParams.get( SERVER_PARAMETER );
    const query = named === null ? "" : `?${ new URLSearchParams( { [ SERVER_PARAMETER ]: named } ).toString() }`;

    redirect( 307, resolve( "/redirect/[identifier=identifier]", { identifier: params.identifier } ) + query );
};
