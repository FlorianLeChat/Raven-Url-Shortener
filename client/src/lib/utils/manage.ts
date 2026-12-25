import { readApiDate } from "./format.js";
import { recordManage } from "./history.js";
import { access } from "#lib/state/access.svelte.js";
import { manager, type ReviewPages } from "#lib/state/manager.svelte.js";
import type { Link, Page, ApiError, ManagedLink } from "#lib/api/types.js";
import { listReports, getManagedLink, listTrustRequests, type ManageResult } from "#lib/api/manage.js";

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
 * Finds when the link accepts a new trust request, while its previous one is too recent. The API has the last word:
 * the clock of the reader may be a few hours off (see `readApiDate()`).
 *
 * @param link Link opened on the management page.
 * @returns The wall time of the API from which the creator can ask again, or null when they already can.
 * @author Claude
 */
export const getNextTrustRequestDate = ( link: ManagedLink ): Date | null =>
{
    if ( link.trustRequest === null )
    {
        return null;
    }

    const next = readApiDate( link.trustRequest.createdAt );

    next.setUTCDate( next.getUTCDate() + access.limits.trustDelayDays );

    return next.getTime() > Date.now() ? next : null;
};
