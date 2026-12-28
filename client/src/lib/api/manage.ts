import { getLocale } from "#lib/locales/runtime.js";
import { server } from "#lib/state/api-server.svelte.js";
import { READ_TIMEOUT, WRITE_TIMEOUT } from "#lib/config/api.js";
import type {
    Link,
    Page,
    ApiError,
    Instance,
    LinkPage,
    AccessKey,
    LinkField,
    LinkReport,
    LinkOptionsInput,
    ManagedLink,
    ReviewStatus,
    AssistantTool,
    TrustRequest,
    LinkStatistics,
    ManagementKey,
    StatisticsDays,
    LinkStateFilter,
    LinkSort,
    InstanceFeatures,
    InstanceStatistics,
    TrustRequestSummary,
    InstanceSettingsInput
} from "./types.js";

/**
 * Outcome of a management request: the answer, the status and error body of the API, or `network` when no answer came
 * back. The status tells a missing link (`404`) from a refused key (`401`, `403`). An API key expired less than 30 days
 * ago is refused with the end of its grace period, the last moment it can still be replaced, as an ISO 8601 date.
 *
 * @author Claude
 */
export type ManageResult<T> =
    | { ok: true; data: T }
    | { ok: false; status: number; error: ApiError; rotationDeadline: string | null }
    | { ok: false; error: "network" };

/**
 * Header of a refusal giving the end of the grace period of an expired API key.
 *
 * @author Claude
 */
const ROTATION_DEADLINE_HEADER = "X-RVN-Api-Key-Rotation-Deadline";

/**
 * Sends a request to an endpoint that manages a link, with the API key of the link or the administrator API key in
 * the `Authorization` header. A `204` answer carries no body and gives `undefined`.
 *
 * @param path Path of the endpoint, from `/v1`.
 * @param key API key of the link or administrator API key.
 * @param method HTTP method of the endpoint.
 * @param body JSON body, if the endpoint reads one.
 * @param accessHeaders Headers of the access key the reader applied, empty without one.
 * @returns The answer or the reason of the failure.
 * @author Claude
 */
const send = async <T>(
    path: string,
    key: string,
    method = "GET",
    body?: object,
    accessHeaders: Record<string, string> = {}
): Promise<ManageResult<T>> =>
{
    const headers: Record<string, string> = {
        ...accessHeaders,
        "Authorization": `Bearer ${ key }`,
        "Accept-Language": getLocale()
    };

    if ( body !== undefined )
    {
        headers[ "Content-Type" ] = "application/json";
    }

    try
    {
        const response = await fetch( `${ server.apiUrl }/v1${ path }`, {
            body: body === undefined ? undefined : JSON.stringify( body ),
            cache: "no-store",
            method,
            signal: AbortSignal.timeout( method === "GET" ? READ_TIMEOUT : WRITE_TIMEOUT ),
            headers
        } );

        if ( response.status === 204 )
        {
            return { ok: true, data: undefined as T };
        }

        if ( response.ok )
        {
            return { ok: true, data: ( await response.json() ) as T };
        }

        const error = ( await response.json() ) as ApiError;
        const rotationDeadline = response.headers.get( ROTATION_DEADLINE_HEADER );

        return { ok: false, status: response.status, error, rotationDeadline };
    }
    catch
    {
        return { ok: false, error: "network" };
    }
};

/**
 * Path of a link, its identifier encoded.
 *
 * @author Claude
 */
const linkPath = ( identifier: string ): string => `/link/${ encodeURIComponent( identifier ) }`;

/**
 * Reads a link and its latest trust request through `GET /v1/link/{identifier}/manage`, which counts no visit.
 *
 * @param identifier UUID or slug of the link.
 * @param key API key of the link or administrator API key.
 * @author Claude
 */
export const getManagedLink = ( identifier: string, key: string ): Promise<ManageResult<ManagedLink>> =>
    send( `${ linkPath( identifier ) }/manage`, key );

/**
 * Searches the links of the instance through `GET /v1/link`, reserved to the administrators.
 *
 * @param key Administrator API key.
 * @param query Part of a slug or a target URL, or a UUID; empty for every link.
 * @param state State the links are in; empty for any.
 * @param sort Order of the links; empty for the most recent first.
 * @param page Page of results, from 1.
 * @author Claude
 */
export const searchLinks = (
    key: string,
    query: string,
    state: LinkStateFilter,
    sort: LinkSort,
    page: number
): Promise<ManageResult<LinkPage>> =>
    send( `/link?${ new URLSearchParams( { query, state, sort, page: String( page ) } ).toString() }`, key );

/**
 * Changes one field of a link through `PATCH /v1/link/{identifier}`. An empty value removes the password, the
 * expiration date or the visit limit.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @param field Field to change.
 * @param value New value of the field.
 * @author Claude
 */
export const patchLink = ( id: string, key: string, field: LinkField, value: string ): Promise<ManageResult<Link>> =>
    send( linkPath( id ), key, "PATCH", { field, value } );

/**
 * Sets the webhook or the MQTT broker of the key of a link through `PUT /v1/link/{identifier}`, for every link of that
 * key. The server tests the destination first. The answer carries the secret of a webhook whose address or service
 * changed, shown once.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @param options Options of the destination.
 * @author Claude
 */
export const updateDestination = ( id: string, key: string, options: LinkOptionsInput ): Promise<ManageResult<Link>> =>
    send( linkPath( id ), key, "PUT", { options } );

/**
 * Takes the webhook or the MQTT broker off the key of a link through `PUT /v1/link/{identifier}`, for every link of
 * that key: an empty address removes it.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @param destination Option holding the address to empty.
 * @author Claude
 */
export const removeDestination = ( id: string, key: string, destination: "webhookUrl" | "mqttUrl" ): Promise<ManageResult<Link>> =>
    send( linkPath( id ), key, "PUT", { options: { [ destination ]: "" } } );

/**
 * Replaces the slug, the UUID or the API key of a link through `POST /v1/link/{identifier}/<part>/<action>`. The
 * answer of a key rotation carries the new key, shown once.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @param part Part of the link to replace.
 * @author Claude
 */
export const replaceLinkPart = ( id: string, key: string, part: "slug" | "id" | "api-key" ): Promise<ManageResult<Link>> =>
    send( `${ linkPath( id ) }/${ part }/${ part === "api-key" ? "rotate" : "regenerate" }`, key, "POST" );

/**
 * Describes a management key through `GET /v1/api-key`, without naming one of its links. The API refuses the
 * administrator API key with a `401`, since it manages no link of its own. The access key the reader applied goes with
 * the request, since a private instance asks for it.
 *
 * @param key API key of one or more links.
 * @param accessHeaders Headers of the access key the reader applied, empty without one.
 * @author Claude
 */
export const getManagementKey = (
    key: string,
    accessHeaders: Record<string, string>
): Promise<ManageResult<ManagementKey>> => send( "/api-key", key, "GET", undefined, accessHeaders );

/**
 * Lists the links managed by the key of a link through `GET /v1/link/{identifier}/api-key/links`, the link itself
 * included, the most recent first.
 *
 * @param identifier UUID or slug of the link.
 * @param key API key of the link or administrator API key.
 * @param page Page of links, from 1.
 * @author Claude
 */
export const listKeyLinks = ( identifier: string, key: string, page: number ): Promise<ManageResult<LinkPage>> =>
    send( `${ linkPath( identifier ) }/api-key/links?page=${ page }`, key );

/**
 * Moves a link to another API key through `POST /v1/link/{identifier}/api-key/attach`, which asks for both keys. The
 * key it leaves is deleted when the link was its last one.
 *
 * @param identifier UUID or slug of the link.
 * @param key Current API key of the link.
 * @param targetKey API key the link joins.
 * @author Claude
 */
export const attachLink = ( identifier: string, key: string, targetKey: string ): Promise<ManageResult<Link>> =>
    send( `${ linkPath( identifier ) }/api-key/attach`, key, "POST", { apiKey: targetKey } );

/**
 * Gives a link that shares its API key a key of its own through `POST /v1/link/{identifier}/api-key/detach`. The
 * answer carries the new key, shown once.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @author Claude
 */
export const detachLink = ( id: string, key: string ): Promise<ManageResult<Link>> =>
    send( `${ linkPath( id ) }/api-key/detach`, key, "POST" );

/**
 * Disables or enables a link through `POST /v1/link/{identifier}/{state}`.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @param enabled Whether the link redirects its visitors.
 * @author Claude
 */
export const setLinkEnabled = ( id: string, key: string, enabled: boolean ): Promise<ManageResult<Link>> =>
    send( `${ linkPath( id ) }/${ enabled ? "enable" : "disable" }`, key, "POST" );

/**
 * Asks the administrator to trust a link through `POST /v1/link/{identifier}/trust-request`. The answer describes
 * the request and its link, read here as the request alone.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @param reason Why the link deserves the trust, 10 to 500 characters.
 * @author Claude
 */
export const requestTrust = ( id: string, key: string, reason: string ): Promise<ManageResult<TrustRequestSummary>> =>
    send( `${ linkPath( id ) }/trust-request`, key, "POST", { reason } );

/**
 * Deletes a link for good through `DELETE /v1/link/{identifier}`.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @author Claude
 */
export const deleteLink = ( id: string, key: string ): Promise<ManageResult<undefined>> =>
    send( linkPath( id ), key, "DELETE" );

/**
 * Reads the visit statistics of a link through `GET /v1/link/{identifier}/statistics`.
 *
 * @param id UUID of the link.
 * @param key API key of the link or administrator API key.
 * @param days Days the statistics cover.
 * @author Claude
 */
export const getLinkStatistics = ( id: string, key: string, days: StatisticsDays ): Promise<ManageResult<LinkStatistics>> =>
    send( `${ linkPath( id ) }/statistics?days=${ days }`, key );

/**
 * Reads the statistics of the instance through `GET /v1/statistics`, reserved to the administrators.
 *
 * @param key Administrator API key.
 * @param days Days the statistics cover.
 * @author Claude
 */
export const getInstanceStatistics = ( key: string, days: StatisticsDays ): Promise<ManageResult<InstanceStatistics>> =>
    send( `/statistics?days=${ days }`, key );

/**
 * Changes features or settings of the instance through `PATCH /v1/instance`, reserved to the administrators.
 *
 * @param key Administrator API key.
 * @param changes Features or groups of settings to change, the others keeping their value.
 * @author Claude
 */
export const updateInstance = (
    key: string,
    changes: Partial<InstanceFeatures & InstanceSettingsInput>
): Promise<ManageResult<Instance>> => send( "/instance", key, "PATCH", changes );

/**
 * Fields of a new access key, or the changes of an existing one: its capabilities, an expiration date as a
 * `YYYY-MM-DD` day, empty when the key never expires, and the tools an AI assistant is limited to, null for no limit.
 *
 * @author Claude
 */
export type AccessKeyInput = { capabilities: string[]; expiresAt: string; assistantTools: AssistantTool[] | null };

/**
 * Writes the fields of an access key as the API takes them, where an empty list of tools means no limit.
 *
 * @param input Fields of the form.
 * @author Claude
 */
const toKeyBody = ( input: AccessKeyInput ) => ( { ...input, assistantTools: input.assistantTools ?? [] } );

/**
 * Lists every access key of the instance through `GET /v1/access-key`, reserved to the administrators.
 *
 * @param key Administrator API key.
 * @author Claude
 */
export const listAccessKeys = ( key: string ): Promise<ManageResult<AccessKey[]>> => send( "/access-key", key );

/**
 * Creates an access key through `POST /v1/access-key`; the answer holds its clear value, never shown again.
 *
 * @param key Administrator API key.
 * @param name Holder of the new key.
 * @param input Capabilities, expiration date and tools of the new key.
 * @author Claude
 */
export const createAccessKey = ( key: string, name: string, input: AccessKeyInput ): Promise<ManageResult<AccessKey>> =>
    send( "/access-key", key, "POST", { name, ...toKeyBody( input ) } );

/**
 * Changes the name of an access key, and its capabilities, its expiration date and its tools when given, through
 * `PATCH /v1/access-key/{id}`. The key the request sends only takes a new name.
 *
 * @param key Administrator API key.
 * @param id Identifier of the access key.
 * @param name New name of the access key.
 * @param input New capabilities, expiration date and tools, or `null` to keep them.
 * @author Claude
 */
export const updateAccessKey = (
    key: string,
    id: string,
    name: string,
    input: AccessKeyInput | null
): Promise<ManageResult<AccessKey>> =>
    send( `/access-key/${ encodeURIComponent( id ) }`, key, "PATCH", { name, ...( input === null ? {} : toKeyBody( input ) ) } );

/**
 * Revokes an access key through `DELETE /v1/access-key/{id}`.
 *
 * @param key Administrator API key.
 * @param id Identifier of the access key.
 * @author Claude
 */
export const revokeAccessKey = ( key: string, id: string ): Promise<ManageResult<AccessKey>> =>
    send( `/access-key/${ encodeURIComponent( id ) }`, key, "DELETE" );

/**
 * Lists a page of the reports waiting for a review through `GET /v1/report`, the oldest first, reserved to the
 * administrators.
 *
 * @param key Administrator API key.
 * @param page Page of reports, from 1.
 * @author Claude
 */
export const listReports = ( key: string, page: number ): Promise<ManageResult<Page<LinkReport>>> =>
    send( `/report?status=pending&page=${ page }`, key );

/**
 * Closes a report through `PATCH /v1/report/{id}`: an accepted one disables its link, a rejected one releases it.
 *
 * @param key Administrator API key.
 * @param id UUID of the report.
 * @param status Decision of the administrator.
 * @param trusted Whether the visitors of a link kept skip the warning page from now on.
 * @author Claude
 */
export const reviewReport = (
    key: string,
    id: string,
    status: ReviewStatus,
    trusted: boolean
): Promise<ManageResult<LinkReport>> => send( `/report/${ encodeURIComponent( id ) }`, key, "PATCH", { status, trusted } );

/**
 * Lists a page of the trust requests waiting for a review through `GET /v1/trust-request`, the oldest first, reserved
 * to the administrators.
 *
 * @param key Administrator API key.
 * @param page Page of requests, from 1.
 * @author Claude
 */
export const listTrustRequests = ( key: string, page: number ): Promise<ManageResult<Page<TrustRequest>>> =>
    send( `/trust-request?status=pending&page=${ page }`, key );

/**
 * Closes a trust request through `PATCH /v1/trust-request/{id}`: an accepted one makes its link trusted.
 *
 * @param key Administrator API key.
 * @param id UUID of the request.
 * @param status Decision of the administrator.
 * @author Claude
 */
export const reviewTrustRequest = ( key: string, id: string, status: ReviewStatus ): Promise<ManageResult<TrustRequest>> =>
    send( `/trust-request/${ encodeURIComponent( id ) }`, key, "PATCH", { status } );

/**
 * Sends a test email through the saved mail server with `POST /v1/instance/test-email`, reserved to the
 * administrators. The API answers once the mail server accepted or refused it.
 *
 * @param key Administrator API key.
 * @param email Address that receives the test.
 * @author Claude
 */
export const sendTestEmail = ( key: string, email: string ): Promise<ManageResult<undefined>> =>
    send( "/instance/test-email", key, "POST", { email } );

/**
 * Lets the links take again a slug that a deleted or renamed link gave up, with `POST /v1/slug/release`, reserved to
 * the administrators.
 *
 * @param key Administrator API key.
 * @param slug Slug given up.
 * @author Claude
 */
export const releaseSlug = ( key: string, slug: string ): Promise<ManageResult<undefined>> =>
    send( "/slug/release", key, "POST", { slug } );
