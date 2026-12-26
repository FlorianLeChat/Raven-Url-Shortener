import { getLocale } from "#lib/locales/runtime.js";
import { server } from "#lib/state/api-server.svelte.js";
import { READ_TIMEOUT, WRITE_TIMEOUT } from "#lib/config/api.js";
import type { Link, ApiError, LinkInput } from "./types.js";

/**
 * Outcome of a creation request: the link, the status and error body of the API, or `network` when no answer came
 * back. The status tells an address leading back to the shortener (`418`) from the other refusals.
 *
 * @author Claude
 */
type CreateLinkResult =
    | { ok: true; link: Link }
    | { ok: false; status: number; error: ApiError }
    | { ok: false; error: "network" };

/**
 * Outcome of reading a link: the link, the status and error body of the API, or `network` when no answer came back.
 * The status tells a missing link (`404`) from a closed one (`410`) or a password to type (`401`, `403`, `429`).
 *
 * @author Claude
 */
type GetLinkResult =
    | { ok: true; link: Link }
    | { ok: false; status: number; error: ApiError }
    | { ok: false; error: "network" };

/**
 * Reads a link through `GET /v1/link/{identifier}`, which also records the visit, in the statistics of the link too.
 * A password protected link is read with its password in the `Authorization` header, as `Password <password>`; a link
 * without one refuses the header. The host of the referrer travels in the `referrer` query parameter rather than in a
 * header, which would cost every visit a CORS preflight.
 *
 * @param identifier UUID or slug of the link.
 * @param referrer Host of the page that led the visitor, or `null` for a direct visit.
 * @param password Password typed by the visitor, or `undefined` for the first attempt.
 * @returns The link or the reason of the failure.
 * @author Claude
 */
export const getLink = async (
    identifier: string,
    referrer: string | null,
    password?: string
): Promise<GetLinkResult> =>
{
    const headers: Record<string, string> = { "Accept-Language": getLocale() };
    const query = referrer === null ? "" : `?${ new URLSearchParams( { referrer } ).toString() }`;

    if ( password !== undefined )
    {
        headers.Authorization = `Password ${ password }`;
    }

    try
    {
        const response = await fetch( `${ server.apiUrl }/v1/link/${ encodeURIComponent( identifier ) }${ query }`, {
            cache: "no-store",
            signal: AbortSignal.timeout( READ_TIMEOUT ),
            headers
        } );

        if ( response.ok )
        {
            return { ok: true, link: ( await response.json() ) as Link };
        }

        return { ok: false, status: response.status, error: ( await response.json() ) as ApiError };
    }
    catch
    {
        return { ok: false, error: "network" };
    }
};

/**
 * Asks `POST /v1/slug` whether a custom slug is still free. The answer is only a hint: another link can take the
 * slug before this one is created, and the creation request has the last word.
 *
 * @param slug Well-formed custom slug.
 * @returns Whether the slug is free, or `null` when the API gave no answer.
 * @author Claude
 */
export const isSlugAvailable = async ( slug: string ): Promise<boolean | null> =>
{
    try
    {
        const response = await fetch( `${ server.apiUrl }/v1/slug`, {
            body: JSON.stringify( { slug } ),
            method: "POST",
            signal: AbortSignal.timeout( READ_TIMEOUT ),
            headers: { "Content-Type": "application/json", "Accept-Language": getLocale() }
        } );

        if ( !response.ok )
        {
            return null;
        }

        return ( ( await response.json() ) as { available: boolean } ).available;
    }
    catch
    {
        return null;
    }
};

/**
 * Creates one short link through `POST /v1/link`. The API translates its error messages from the
 * `Accept-Language` header, so the reader's locale is sent with the request.
 *
 * @param input Address, optional slug, options and CAPTCHA solution of the link.
 * @param headers Headers carrying the key the reader unlocked the options with, empty without one.
 * @returns The created link or the reason of the failure.
 * @author Claude
 */
export const createLink = async ( input: LinkInput, headers: Record<string, string> = {} ): Promise<CreateLinkResult> =>
{
    try
    {
        const response = await fetch( `${ server.apiUrl }/v1/link`, {
            body: JSON.stringify( input ),
            method: "POST",
            signal: AbortSignal.timeout( WRITE_TIMEOUT ),
            headers: { ...headers, "Content-Type": "application/json", "Accept-Language": getLocale() }
        } );

        if ( response.ok )
        {
            return { ok: true, link: ( await response.json() ) as Link };
        }

        return { ok: false, status: response.status, error: ( await response.json() ) as ApiError };
    }
    catch
    {
        return { ok: false, error: "network" };
    }
};
