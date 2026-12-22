import { recordManage } from "./history.js";
import { manager } from "#lib/state/manager.svelte.js";
import type { Link, ApiError, ManagedLink } from "#lib/api/types.js";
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
 * Reads the reports and the trust requests waiting for a review. An answer that comes after a review, a newer reading or
 * the end of the session is dropped.
 *
 * @returns The refusal of the API or `network`, or `null` once both are read.
 * @author Claude
 */
export const loadReviews = async (): Promise<ApiError | "network" | null> =>
{
    const revision = ++manager.reviewsRevision;
    const [ reports, trustRequests ] = await Promise.all( [ listReports( manager.key ), listTrustRequests( manager.key ) ] );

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
 * Tells whether the API refuses every change of the link: disabled, or reported and waiting for its review. A disabled
 * link still accepts its enabling, a reported one nothing until the review.
 *
 * @param link Link opened on the management page.
 * @returns Whether its settings and actions stay locked.
 * @author Claude
 */
export const isLinkLocked = ( link: Link ): boolean => !link.enabled || link.reported;
