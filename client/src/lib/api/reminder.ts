import type { ApiError } from "./types.js";
import { WRITE_TIMEOUT } from "#lib/config/api.js";
import { getLocale } from "#lib/locales/runtime.js";
import { server } from "#lib/state/api-server.svelte.js";

/**
 * Outcome of a confirmation: done, refused with the error body of the API, or `network` when no answer came back.
 *
 * @author Claude
 */
type ConfirmReminderResult = { ok: true } | { ok: false; error: ApiError } | { ok: false; error: "network" };

/**
 * Confirms the reminder address of a link through `POST /v1/reminder-email/confirm`, with the token of the email
 * sent to that address. The API translates its error message from the `Accept-Language` header.
 *
 * @param token Token read from the fragment of the address the email links to.
 * @returns Whether the address is confirmed, or the reason of the failure.
 * @author Claude
 */
export const confirmReminder = async ( token: string ): Promise<ConfirmReminderResult> =>
{
    try
    {
        const response = await fetch( `${ server.apiUrl }/v1/reminder-email/confirm`, {
            body: JSON.stringify( { token } ),
            method: "POST",
            signal: AbortSignal.timeout( WRITE_TIMEOUT ),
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
