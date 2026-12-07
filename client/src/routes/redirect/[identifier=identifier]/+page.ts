/**
 * The redirection page depends on the link in its address, unknown at build time: it is not prerendered, and the
 * static host answers it with the fallback page, which renders it in the browser. That page is `404.html`, served
 * with the status 404 by default: the browser renders it all the same, but the host or the proxy of a deployment
 * answers `/redirect/*`, and the bare short links of the route `[identifier=identifier]`, with that file and the
 * status 200, so a short link never reads as a missing page in the logs, the cache or a link checker. An unknown path
 * keeps its 404.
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
