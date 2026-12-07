import { PUBLIC_API_URL } from "$app/env/public";
import { getLocale } from "#lib/locales/runtime.js";
import type { ApiError, ReportInput } from "./types.js";

/**
 * Outcome of a report: sent, refused with the error body of the API, or `network` when no answer came back.
 *
 * @author Claude
 */
type ReportLinkResult = { ok: true } | { ok: false; error: ApiError } | { ok: false; error: "network" };

/**
 * Reports a link through `POST /v1/link/{identifier}/report`. The API translates its error messages from the
 * `Accept-Language` header, and writes the outcome of the review to the reporter in that language.
 *
 * @param id UUID of the reported link.
 * @param input Reason, optional email address and CAPTCHA solution of the report.
 * @returns Whether the report was filed, or the reason of the failure.
 * @author Claude
 */
export const reportLink = async ( id: string, input: ReportInput ): Promise<ReportLinkResult> =>
{
    try
    {
        const response = await fetch( `${ PUBLIC_API_URL }/v1/link/${ encodeURIComponent( id ) }/report`, {
            body: JSON.stringify( input ),
            method: "POST",
            headers: { "Content-Type": "application/json", "Accept-Language": getLocale() }
        } );

        if ( response.ok )
        {
            return { ok: true };
        }

        return { ok: false, error: ( await response.json() ) as ApiError };
    }
    catch
    {
        return { ok: false, error: "network" };
    }
};
