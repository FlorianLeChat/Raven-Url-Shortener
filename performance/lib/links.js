import http from "k6/http";
import { fail } from "k6";
import { adminHeaders, createRequest } from "./api.js";
import { API_URL, SLUG_PREFIX, ADMIN_API_KEY } from "./config.js";

/**
 * Requests sent at once by the setup and the cleanup.
 *
 * @author Claude
 */
const BATCH_SIZE = 5;

/**
 * Builds a slug no other run uses.
 *
 * @returns {string}
 * @author Claude
 */
export const createSlug = () =>
    `${ SLUG_PREFIX }${ Date.now().toString( 36 ) }${ Math.random().toString( 36 ).slice( 2, 8 ).padEnd( 6, "0" ) }`;

/**
 * Picks a random item of a list.
 *
 * @template T
 * @param {T[]} items - List, not empty.
 * @returns {T}
 * @author Claude
 */
export const pick = ( items ) => items[ Math.floor( Math.random() * items.length ) ];

/**
 * Sends requests in batches of `BATCH_SIZE` and stops the run on the first one refused.
 *
 * @param {object[]} requests - Requests built by `createRequest()`.
 * @param {number[]} statuses - Accepted statuses.
 * @returns {object[]} The responses, in the order of the requests.
 * @author Claude
 */
const sendAll = ( requests, statuses ) =>
{
    const responses = [];

    for ( let index = 0; index < requests.length; index += BATCH_SIZE )
    {
        responses.push( ...http.batch( requests.slice( index, index + BATCH_SIZE ) ) );
    }

    const refused = responses.find( ( { status } ) => !statuses.includes( status ) );

    if ( refused )
    {
        fail( `The API at ${ API_URL } answered ${ refused.status } to an administrator request: ${ refused.body }` );
    }

    return responses;
};

/**
 * Creates the links a scenario reads. The administrator creates them, so the API never requests their target URL.
 *
 * @param {number} count - Number of links.
 * @param {object} options - `options` of each link.
 * @returns {{ slug: string, apiKey: string | null }[]}
 * @author Claude
 */
export const createLinks = ( count, options = {} ) =>
{
    if ( !ADMIN_API_KEY )
    {
        fail( "RAVEN_ADMIN_API_KEY is required: the administrator API key creates and deletes the links of the run." );
    }

    const requests = Array.from( { length: count }, () => createRequest( "POST", "/v1/link", {
        body: { url: "https://example.org/performance", slug: createSlug(), options },
        headers: adminHeaders()
    } ) );

    return sendAll( requests, [ 201 ] ).map( ( response ) =>
    {
        const link = response.json();

        return { slug: link.slug, apiKey: link.options.apiKey };
    } );
};

/**
 * Deletes every link whose slug starts with the prefix of the runs, those an interrupted run left behind included.
 * The search also finds the prefix inside a slug or a target URL: such a link is left alone, and the cleanup stops once
 *  a page holds nothing else.
 *
 * @author Claude
 */
export const deleteLinks = () =>
{
    const search = createRequest( "GET", "/v1/link", {
        path: `/v1/link?query=${ SLUG_PREFIX }`,
        headers: adminHeaders()
    } );

    for ( ;; )
    {
        const [ response ] = sendAll( [ search ], [ 200 ] );
        const slugs = response.json( "items" )
            .map( ( { slug } ) => slug )
            .filter( ( slug ) => slug.startsWith( SLUG_PREFIX ) );

        if ( slugs.length === 0 ) return;

        const deletions = slugs.map( ( slug ) => createRequest( "DELETE", "/v1/link/{slug}", {
            path: `/v1/link/${ slug }`,
            headers: adminHeaders()
        } ) );

        sendAll( deletions, [ 204, 404 ] );
    }
};
