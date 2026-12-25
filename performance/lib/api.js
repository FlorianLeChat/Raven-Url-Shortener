import http from "k6/http";
import { check } from "k6";
import { API_URL, ACCESS_KEY, ADMIN_API_KEY } from "./config.js";

/**
 * Failures each virtual user writes in the console, so an API that breaks down does not flood it.
 *
 * @author Claude
 */
const MAX_LOGGED_FAILURES = 3;

let loggedFailures = 0;

/**
 * Headers of a visitor, with the access key when one is set.
 *
 * @param {Record<string, string>} headers - Headers to add.
 * @returns {Record<string, string>}
 * @author Claude
 */
export const visitorHeaders = ( headers = {} ) => ( {
    "Content-Type": "application/json",
    ...( ACCESS_KEY ? { "X-RVN-Api-Key": ACCESS_KEY } : {} ),
    ...headers
} );

/**
 * Headers of the administrator.
 *
 * @returns {Record<string, string>}
 * @author Claude
 */
export const adminHeaders = () => ( {
    "Content-Type": "application/json",
    "Authorization": `Bearer ${ ADMIN_API_KEY }`
} );

/**
 * Describes a request, for `send()` or `http.batch()`.
 *
 * @param {string} method - HTTP method.
 * @param {string} route - Route with its placeholders, such as `/v1/link/{slug}`, which names the request in the
 *  metrics.
 * @param {{ path?: string, body?: object, headers?: Record<string, string> }} request - Path when it differs from the
 *  route, JSON body, and headers, those of a visitor by default.
 * @returns {{ method: string, url: string, body: string | null, params: object }}
 * @author Claude
 */
export const createRequest = ( method, route, { path = route, body, headers = visitorHeaders() } = {} ) => ( {
    method,
    url: `${ API_URL }${ path }`,
    body: body ? JSON.stringify( body ) : null,
    params: { headers, timeout: "15s", tags: { name: `${ method } ${ route }` } }
} );

/**
 * Sends a request and checks its status. A failure is logged with the identifier the API gave the request, which finds
 *  its records in the logs of the API, and in Loki when they are sent there.
 *
 * @param {string} method - HTTP method.
 * @param {string} route - Route with its placeholders (see `createRequest()`).
 * @param {object} request - Rest of the request (see `createRequest()`).
 * @param {number} expectedStatus - Status of a success.
 * @returns {import("k6/http").RefinedResponse<"text">}
 * @author Claude
 */
export const send = ( method, route, request = {}, expectedStatus = 200 ) =>
{
    const { url, body, params } = createRequest( method, route, request );
    const response = http.request( method, url, body, params );
    const isExpected = check( response, {
        [ `${ method } ${ route } answers ${ expectedStatus }` ]: ( { status } ) => status === expectedStatus
    } );

    if ( !isExpected && loggedFailures < MAX_LOGGED_FAILURES )
    {
        const requestId = response.headers[ "X-Rvn-Request-Id" ] || "none";

        loggedFailures++;
        console.error(
            `${ method } ${ route }: status ${ response.status }, request ${ requestId } ${ response.error }`
        );
    }

    return response;
};
