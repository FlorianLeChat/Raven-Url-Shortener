import { createOptions } from "./lib/config.js";
import { send, visitorHeaders } from "./lib/api.js";
import { createLinks, deleteLinks, pick } from "./lib/links.js";

/**
 * Visits of password protected links: each one checks a bcrypt hash, slow on purpose, on a thread of the API.
 *
 * @author Claude
 */
export const options = createOptions( "passwords", { rate: 2, p95: 1000 } );

const PASSWORD = "k6-raven-password";

/**
 * Creates the protected links.
 *
 * @author Claude
 */
export const setup = () => createLinks( 10, { password: PASSWORD } );

/**
 * Visits one link with the right password: a wrong one would soon reach the limit of attempts.
 *
 * @param {{ slug: string }[]} links - Links of the setup.
 * @author Claude
 */
export default function ( links )
{
    send( "GET", "/v1/link/{slug}", {
        path: `/v1/link/${ pick( links ).slug }`,
        headers: visitorHeaders( { Authorization: `Password ${ PASSWORD }` } )
    } );
}

export const teardown = deleteLinks;
