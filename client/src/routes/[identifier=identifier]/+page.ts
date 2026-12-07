import { resolve } from "$app/paths";
import { redirect } from "@sveltejs/kit";
import type { PageLoad } from "./$types";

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
 * the site with the same name, such as `/legal`, wins over this route.
 *
 * @author Claude
 */
export const load: PageLoad = ( { params } ) =>
{
    redirect( 307, resolve( "/redirect/[identifier=identifier]", { identifier: params.identifier } ) );
};
