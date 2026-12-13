import { resolve } from "$app/paths";
import { goto } from "$app/navigation";

/**
 * Whether the navigation under way is a redirect, read by the root layout while the navigation starts.
 *
 * @author Claude
 */
let redirecting = false;

/**
 * Sends the reader to another page in place of the current one, without the view transition of a navigation: the
 * reader did not ask for this move, and WebKit crashes the tab when a view transition starts while a page that just
 * loaded hands over to another.
 *
 * @param route Route of the page, resolved against the base path of the site.
 * @author Claude
 */
export const redirectTo = async ( route: "/" | "/setup" ): Promise<void> =>
{
    redirecting = true;

    try
    {
        await goto( resolve( route ), { replaceState: true } );
    }
    finally
    {
        redirecting = false;
    }
};

/**
 * Tells whether the navigation that starts is a redirect (see redirectTo()).
 *
 * @author Claude
 */
export const isRedirecting = (): boolean => redirecting;
