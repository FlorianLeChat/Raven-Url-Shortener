import { getLocale } from "#lib/locales/runtime.js";
import { server } from "#lib/state/api-server.svelte.js";
import { READ_TIMEOUT, WRITE_TIMEOUT } from "#lib/config/api.js";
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
 * @param address Address of the server to ask, the one of the current page by default.
 * @returns The instance or the reason of the failure.
 * @author Claude
 */
export const getInstance = async (
    headers: Record<string, string> = {},
    address: string = server.apiUrl
): Promise<InstanceResult> =>
{
    try
    {
        const response = await fetch( `${ address }/v1/instance`, {
            cache: "no-store",
            signal: AbortSignal.timeout( READ_TIMEOUT ),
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
 * Longest a server the reader wants to use may take to answer, in milliseconds.
 *
 * @author Claude
 */
const CHECK_TIMEOUT = 10_000;

/**
 * Why a server cannot be used: no answer the browser may read (a wrong address, a server that is down, or a private
 * API that does not allow this site), a private API that wants its key with every request, or an answer that is not
 * the one of a Raven API.
 *
 * @author Claude
 */
export type ServerProblem = "unreachable" | "private" | "unknown";

/**
 * Whether an answer has the shape of an instance, so an address of anything else than a Raven API is refused.
 *
 * @param value Body of the answer.
 * @author Claude
 */
const isInstance = ( value: unknown ): boolean =>
{
    const instance = value as Partial<Record<keyof Instance, unknown>> | null;

    return typeof instance === "object" && instance !== null
        && typeof instance.initialized === "boolean" && typeof instance.version === "string"
        && typeof instance.features === "object" && typeof instance.captcha === "object";
};

/**
 * Checks that an address answers as a Raven API this site can use, through `GET /v1/instance`, before the reader
 * switches to it.
 *
 * @param address Address of the server.
 * @returns `null` when the server can be used, or the reason why not.
 * @author Claude
 */
export const checkServer = async ( address: string ): Promise<ServerProblem | null> =>
{
    let response: Response;

    try
    {
        response = await fetch( `${ address }/v1/instance`, {
            cache: "no-store",
            signal: AbortSignal.timeout( CHECK_TIMEOUT ),
            headers: { "Accept-Language": getLocale() }
        } );
    }
    catch
    {
        return "unreachable";
    }

    if ( response.status === 403 )
    {
        return "private";
    }

    try
    {
        return response.ok && isInstance( await response.json() ) ? null : "unknown";
    }
    catch
    {
        return "unknown";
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
        const response = await fetch( `${ server.apiUrl }/v1/instance/setup`, {
            body: JSON.stringify( { token, ...features, ...settings } ),
            cache: "no-store",
            method: "POST",
            signal: AbortSignal.timeout( WRITE_TIMEOUT ),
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

/**
 * Checks a setup token through `POST /v1/instance/setup-token`, which leaves it valid for the setup.
 *
 * @param token Setup token the operator typed.
 * @returns `null` when the token is valid, the message of the API when it refuses it, or `network` without an answer.
 * @author Claude
 */
export const checkSetupToken = async ( token: string ): Promise<ApiError | "network" | null> =>
{
    try
    {
        const response = await fetch( `${ server.apiUrl }/v1/instance/setup-token`, {
            body: JSON.stringify( { token } ),
            cache: "no-store",
            method: "POST",
            signal: AbortSignal.timeout( READ_TIMEOUT ),
            headers: { "Content-Type": "application/json", "Accept-Language": getLocale() }
        } );

        return response.ok ? null : ( await response.json() ) as ApiError;
    }
    catch
    {
        return "network";
    }
};
