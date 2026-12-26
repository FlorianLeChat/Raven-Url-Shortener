import { WRITE_TIMEOUT } from "#lib/config/api.js";
import { getLocale } from "#lib/locales/runtime.js";
import type { ApiError, ReportInput } from "./types.js";
import { server } from "#lib/state/api-server.svelte.js";

/**
 * Outcome of a report: sent, refused with the status and the error body of the API, or `network` when no answer came back.
 *
 * @author Claude
 */
type ReportLinkResult = { ok: true } | { ok: false; status: number; error: ApiError } | { ok: false; error: "network" };

/**
 * Reports a link through `POST /v1/link/{identifier}/report`. The API translates its error messages from the
 * `Accept-Language` header, and writes the outcome of the review to the reporter in that language.
 *
 * @param id UUID or slug of the reported link.
 * @param input Reason, optional email address and CAPTCHA solution of the report.
 * @returns Whether the report was filed, or the reason of the failure.
 * @author Claude
 */
export const reportLink = async ( id: string, input: ReportInput ): Promise<ReportLinkResult> =>
{
    try
    {
        const response = await fetch( `${ server.apiUrl }/v1/link/${ encodeURIComponent( id ) }/report`, {
            body: JSON.stringify( input ),
            method: "POST",
            signal: AbortSignal.timeout( WRITE_TIMEOUT ),
            headers: { "Content-Type": "application/json", "Accept-Language": getLocale() }
        } );

        if ( response.ok )
        {
            return { ok: true };
        }

        return { ok: false, status: response.status, error: ( await response.json() ) as ApiError };
    }
    catch
    {
        return { ok: false, error: "network" };
    }
};
