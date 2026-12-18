import { PUBLIC_API_URL } from "$app/env/public";
import { getLocale } from "#lib/locales/runtime.js";
import type { Instance, ApiError, InstanceSetup, InstanceFeatures, InstanceSettingsInput } from "./types.js";

/**
 * Outcome of reading the instance: its answer, `rejected` when the API refused the credential sent, or `network`
 * when no answer came back.
 *
 * @author Claude
 */
type InstanceResult = { ok: true; data: Instance } | { ok: false; error: "rejected" | "network" };

/**
 * Kind of key a reader typed, as the API recognized it: the administrator API key, or an access key and its
 * capabilities.
 *
 * @author Claude
 */
export type KeyIdentity = { kind: "admin" } | { kind: "access"; capabilities: string[] };

/**
 * Outcome of recognizing a key: its kind and the features of the instance, or the reason of the failure.
 *
 * @author Claude
 */
type IdentifyResult = { ok: true; identity: KeyIdentity; instance: Instance } | { ok: false; error: "invalid" | "network" };

/**
 * Header carrying an access key, which the `Authorization` header never carries.
 *
 * @author Claude
 */
export const ACCESS_KEY_HEADER = "X-RVN-Api-Key";

/**
 * Headers sending a key the way the API expects it for its kind.
 *
 * @param identity Kind of the key.
 * @param key Key the reader typed.
 * @author Claude
 */
export const keyHeaders = ( identity: KeyIdentity, key: string ): Record<string, string> =>
    ( identity.kind === "admin" ? { Authorization: `Bearer ${ key }` } : { [ ACCESS_KEY_HEADER ]: key } );

/**
 * Reads the instance through `GET /v1/instance`, with the headers of a key when one is given.
 *
 * @param headers Headers carrying the key, empty for an anonymous reader.
 * @returns The instance or the reason of the failure.
 * @author Claude
 */
export const getInstance = async ( headers: Record<string, string> = {} ): Promise<InstanceResult> =>
{
    try
    {
        const response = await fetch( `${ PUBLIC_API_URL }/v1/instance`, {
            cache: "no-store",
            headers: { ...headers, "Accept-Language": getLocale() }
        } );

        if ( response.ok )
        {
            return { ok: true, data: ( await response.json() ) as Instance };
        }

        return { ok: false, error: "rejected" };
    }
    catch
    {
        return { ok: false, error: "network" };
    }
};

/**
 * Tells which kind of key a reader typed, without asking them: the API accepts the administrator API key in the
 * `Authorization` header and an access key in `X-RVN-Api-Key`. The administrator API key is tried first: in the other
 * header it would pass for a plain access key.
 *
 * @param key Key the reader typed.
 * @returns The kind of the key and the features of the instance, or the reason of the failure.
 * @author Claude
 */
export const identifyKey = async ( key: string ): Promise<IdentifyResult> =>
{
    const asAdmin = await getInstance( keyHeaders( { kind: "admin" }, key ) );

    if ( asAdmin.ok && asAdmin.data.caller.admin )
    {
        return { ok: true, identity: { kind: "admin" }, instance: asAdmin.data };
    }

    const asAccessKey = await getInstance( keyHeaders( { kind: "access", capabilities: [] }, key ) );

    if ( asAccessKey.ok )
    {
        const { capabilities } = asAccessKey.data.caller;

        return { ok: true, identity: { kind: "access", capabilities }, instance: asAccessKey.data };
    }

    const isNetworkFailure = !asAdmin.ok && asAdmin.error === "network";

    return { ok: false, error: isNetworkFailure || asAccessKey.error === "network" ? "network" : "invalid" };
};

/**
 * Outcome of the setup: the instance and its administrator API key, the refusal of the API, or `network` when no
 * answer came back.
 *
 * @author Claude
 */
type SetupResult = { ok: true; data: InstanceSetup } | { ok: false; status: number; error: ApiError } | { ok: false; error: "network" };

/**
 * Sets a new instance up through `POST /v1/instance/setup`, with the setup token printed by the server.
 *
 * @param token Setup token the operator typed.
 * @param features Features chosen for the instance.
 * @param settings Other settings chosen for the instance.
 * @returns The instance and its administrator API key, or the reason of the failure.
 * @author Claude
 */
export const setUpInstance = async (
    token: string,
    features: InstanceFeatures,
    settings: InstanceSettingsInput
): Promise<SetupResult> =>
{
    try
    {
        const response = await fetch( `${ PUBLIC_API_URL }/v1/instance/setup`, {
            body: JSON.stringify( { token, ...features, ...settings } ),
            cache: "no-store",
            method: "POST",
            headers: { "Content-Type": "application/json", "Accept-Language": getLocale() }
        } );

        if ( response.ok )
        {
            return { ok: true, data: ( await response.json() ) as InstanceSetup };
        }

        return { ok: false, status: response.status, error: ( await response.json() ) as ApiError };
    }
    catch
    {
        return { ok: false, error: "network" };
    }
};
