import { createOptions } from "./lib/config.js";
import { createLinks, deleteLinks, pick } from "./lib/links.js";
import { adminHeaders, send, visitorHeaders } from "./lib/api.js";

/**
 * Pages of the owners and of the administrator: the statistics of a link and of the instance, and the search of links.
 * Their queries read many rows, so run it on a database about the size of production.
 *
 * @author Claude
 */
export const options = createOptions( "management", { rate: 5, p95: 800 } );

/**
 * Creates links that each have a management key.
 *
 * @author Claude
 */
export const setup = () => createLinks( 10, { apiManagement: true } );

/**
 * Reads the statistics of a link as its owner, then the statistics of the instance and a search as the administrator.
 *
 * @param {{ slug: string, apiKey: string }[]} links - Links of the setup.
 * @author Claude
 */
export default function ( links )
{
    const { slug, apiKey } = pick( links );

    send( "GET", "/v1/link/{slug}/statistics", {
        path: `/v1/link/${ slug }/statistics?days=30`,
        headers: visitorHeaders( { Authorization: `Bearer ${ apiKey }` } )
    } );
    send( "GET", "/v1/statistics", { path: "/v1/statistics?days=365", headers: adminHeaders() } );
    send( "GET", "/v1/link", { path: "/v1/link?query=example", headers: adminHeaders() } );
}

export const teardown = deleteLinks;
