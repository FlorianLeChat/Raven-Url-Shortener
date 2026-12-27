import { recordManage } from "./history.js";
import * as m from "#lib/locales/messages.js";
import { access } from "#lib/state/access.svelte.js";
import type { ReviewDecision } from "#lib/config/manage.js";
import { isSingular, readApiDate, formatNumber } from "./format.js";
import { manager, type ReviewPages } from "#lib/state/manager.svelte.js";
import type { Link, Page, ApiError, ReviewItem, ManagedLink } from "#lib/api/types.js";
import {
    listReports,
    listKeyLinks,
    getManagedLink,
    listTrustRequests,
    type ManageResult
} from "#lib/api/manage.js";

/**
 * Opens a link for the administrator, from their search or from the statistics of the instance, and adds it to the
 * history of the browser above the screen it was opened from. A refusal of the API is returned for the caller to show.
 *
 * @param id UUID of the link.
 * @returns The answer of the API.
 * @author Claude
 */
export const openAsAdmin = async ( id: string ): Promise<ManageResult<ManagedLink>> =>
{
    const result = await getManagedLink( id, manager.key );

    if ( result.ok )
    {
        manager.link = result.data;
        manager.deletedSlug = null;
        await recordManage( { ...manager.searchEntry, link: true }, result.data.slug );
    }

    return result;
};

/**
 * Words the question asked before a management key is replaced, with the number of links it manages, since each of them
 * loses the old key at once. Without an answer of the API, the question goes without the number.
 *
 * @param link Link whose key is replaced.
 * @author Claude
 */
export const askKeyReplacement = async ( link: Link ): Promise<string> =>
{
    const links = await listKeyLinks( link.id, manager.key, 1 );

    if ( !links.ok )
    {
        return m.manage_action_key_question();
    }

    return isSingular( links.data.total )
        ? m.manage_action_key_question_one( { slug: link.slug } )
        : m.manage_action_key_question_other( { count: formatNumber( links.data.total ) } );
};

/**
 * Reads one list of the queue. A page the reviews left empty gives way to the last one that still holds something.
 *
 * @param list Function of the API that lists a page.
 * @param page Page to read, from 1.
 * @returns The answer of the API.
 * @author Claude
 */
const readReviews = async <T>(
    list: ( key: string, page: number ) => Promise<ManageResult<Page<T>>>,
    page: number
): Promise<ManageResult<Page<T>>> =>
{
    const result = await list( manager.key, page );
    const isPastTheEnd = result.ok && result.data.items.length === 0 && page > 1;

    if ( !isPastTheEnd )
    {
        return result;
    }

    return list( manager.key, Math.max( 1, Math.ceil( result.data.total / result.data.pageSize ) ) );
};

/**
 * Reads the reports and the trust requests waiting for a review, each on the page in view unless another one is asked
 * for. An answer that comes after a review, a newer reading or the end of the session is dropped.
 *
 * @param pages Page to open in a list, from 1.
 * @returns The refusal of the API or `network`, or `null` once both are read.
 * @author Claude
 */
export const loadReviews = async (
    pages: Partial<Record<keyof ReviewPages, number>> = {}
): Promise<ApiError | "network" | null> =>
{
    const revision = ++manager.reviewsRevision;
    const [ reports, trustRequests ] = await Promise.all( [
        readReviews( listReports, pages.reports ?? manager.reviews?.reports.page ?? 1 ),
        readReviews( listTrustRequests, pages.trustRequests ?? manager.reviews?.trustRequests.page ?? 1 )
    ] );

    if ( revision !== manager.reviewsRevision )
    {
        return null;
    }

    if ( !reports.ok )
    {
        return reports.error;
    }

    if ( !trustRequests.ok )
    {
        return trustRequests.error;
    }

    manager.reviews = { reports: reports.data, trustRequests: trustRequests.data };

    return null;
};

/**
 * Tells whether the address of a link changed since its creator asked for trust. The API then refuses to accept the
 * request, whose reason was given for another address.
 *
 * @param item Report or trust request.
 * @author Claude
 */
export const isOutdatedRequest = ( item: ReviewItem ): boolean => "requestedUrl" in item && item.requestedUrl !== item.link.url;

/**
 * Keeps the decisions the API accepts on every given item: a link Google suspects cannot be trusted, and an outdated
 * trust request can only be rejected.
 *
 * @param decisions Decisions of the list.
 * @param items Reports or trust requests to review.
 * @author Claude
 */
export const offerDecisions = ( decisions: ReviewDecision[], items: ReviewItem[] ): ReviewDecision[] =>
{
    const holdsScan = items.some( ( item ) => "source" in item && item.source === "safe_browsing" );
    const holdsOutdated = items.some( isOutdatedRequest );

    return decisions.filter( ( { isUnsafe, status } ) => ( !holdsScan || !isUnsafe ) && ( !holdsOutdated || status === "rejected" ) );
};

/**
 * Tells whether a report closes the link to its visitors and to its creator until an administrator reviews it. A report
 * of a trusted link waits for its review too, but closes nothing.
 *
 * @param link Link opened on the management page.
 * @returns Whether the link waits for its review, closed.
 * @author Claude
 */
export const isUnderReview = ( link: Link ): boolean => link.reported && !link.trusted;

/**
 * Tells whether the API refuses every change of the link: disabled, or closed by a report until its review. A disabled
 * link still accepts its enabling, a reported one nothing until the review.
 *
 * @param link Link opened on the management page.
 * @returns Whether its settings and actions stay locked.
 * @author Claude
 */
export const isLinkLocked = ( link: Link ): boolean => !link.enabled || isUnderReview( link );

/**
 * Tells whether the API refuses to change the fields, the slug and the UUID of the link because its trust request waits
 * for a review. The administrator changes them anyway, and everyone may still disable or delete the link.
 *
 * @param link Link opened on the management page.
 * @returns Whether its settings stay locked until the review.
 * @author Claude
 */
export const isAwaitingTrust = ( link: ManagedLink ): boolean =>
    manager.role !== "admin" && link.trustRequest?.status === "pending";

/**
 * Tells why the fields of the link are locked, in one line.
 *
 * @param link Link opened on the management page.
 * @returns The reason, or null when they accept changes.
 * @author Claude
 */
export const describeLock = ( link: ManagedLink ): string | null =>
{
    if ( isUnderReview( link ) )
    {
        return m.manage_settings_under_review();
    }

    if ( !link.enabled )
    {
        return m.manage_settings_locked();
    }

    return isAwaitingTrust( link ) ? m.manage_settings_awaiting_trust() : null;
};

/**
 * Finds when the link accepts a new trust request, while its previous one is too recent. The API has the last word,
 * since the clock of the reader may be wrong.
 *
 * @param link Link opened on the management page.
 * @returns The instant from which the creator can ask again, or null when they already can.
 * @author Claude
 */
export const getNextTrustRequestDate = ( link: ManagedLink ): Date | null =>
{
    if ( link.trustRequest === null )
    {
        return null;
    }

    const next = readApiDate( link.trustRequest.createdAt );

    next.setDate( next.getDate() + access.limits.trustDelayDays );

    return next.getTime() > Date.now() ? next : null;
};
