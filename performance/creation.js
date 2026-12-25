import { fail } from "k6";
import { createSlug, deleteLinks } from "./lib/links.js";
import { ADMIN_API_KEY, createOptions } from "./lib/config.js";
import { adminHeaders, send, visitorHeaders } from "./lib/api.js";

/**
 * Creation of links: the availability check of the slug, then the creation.
 * The administrator creates them by default, so the API requests no target URL and the run measures the API alone.
 *  With `RAVEN_TARGET_URL`, a visitor creates them, and the API requests that address before each creation: use a site
 *  of your own.
 *
 * @author Claude
 */
export const options = createOptions( "creation", { rate: 5, p95: 500 } );

const TARGET_URL = __ENV.RAVEN_TARGET_URL || "";

/**
 * Refuses to start without the key that deletes the links afterwards.
 *
 * @author Claude
 */
export const setup = () =>
{
    if ( !ADMIN_API_KEY )
    {
        fail( "RAVEN_ADMIN_API_KEY is required: the administrator API key deletes the links of the run." );
    }
};

/**
 * Creates one link.
 *
 * @author Claude
 */
export default function ()
{
    const slug = createSlug();

    send( "POST", "/v1/slug", { body: { slug } } );
    send( "POST", "/v1/link", {
        body: { url: TARGET_URL || "https://example.org/performance", slug },
        headers: TARGET_URL ? visitorHeaders() : adminHeaders()
    }, 201 );
}

export const teardown = deleteLinks;
