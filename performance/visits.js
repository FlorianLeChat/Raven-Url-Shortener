import { createOptions } from "./lib/config.js";
import { send, visitorHeaders } from "./lib/api.js";
import { createLinks, deleteLinks, pick } from "./lib/links.js";

/**
 * Visits of short links: the busiest path of the API, which reads the link and writes its statistics.
 * Half of the visits go to a single link, as when a link spreads, since they then update the same rows.
 *
 * @author Claude
 */
export const options = createOptions( "visits", { rate: 50, p95: 300 } );

/**
 * User agents of the visitors, which the statistics count apart.
 *
 * @author Claude
 */
const USER_AGENTS = [
    "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36",
    "Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0",
    "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile Safari/604.1"
];

/**
 * Hosts the visitors come from, an empty one for a direct visit.
 *
 * @author Claude
 */
const REFERRERS = [ "", "example.org", "example.com" ];

/**
 * Creates the visited links.
 *
 * @author Claude
 */
export const setup = () => createLinks( 50 );

/**
 * Visits one link.
 *
 * @param {{ slug: string }[]} links - Links of the setup.
 * @author Claude
 */
export default function ( links )
{
    const isPopularLink = Math.random() < 0.5;
    const { slug } = isPopularLink ? links[ 0 ] : pick( links );

    send( "GET", "/v1/link/{slug}", {
        path: `/v1/link/${ slug }?referrer=${ pick( REFERRERS ) }`,
        headers: visitorHeaders( { "User-Agent": pick( USER_AGENTS ) } )
    } );
}

export const teardown = deleteLinks;
