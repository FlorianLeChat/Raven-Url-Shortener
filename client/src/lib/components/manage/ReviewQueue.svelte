<script lang="ts">
    /**
     * Review tab of the administrator: the reports of the visitors, then the trust requests of the creators, the oldest
     * first. Both are read again each time the tab opens, since other administrators and the console work on the same
     * queue. A decision takes its row away (see ReviewList).
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import ReviewList from "./ReviewList.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { loadReviews } from "#lib/utils/manage.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { reviewReport, reviewTrustRequest } from "#lib/api/manage.js";
    import { manager, type ReviewPages } from "#lib/state/manager.svelte.js";
    import { TRUST_DECISIONS, REPORT_DECISIONS } from "#lib/config/manage.js";

    let loading = $state( true );
    let error = $state<string | null>( null );

    /**
     * Reads the queue, or says why it could not.
     *
     * @param pages Page to open in a list, from 1.
     * @author Claude
     */
    const load = async ( pages?: Partial<Record<keyof ReviewPages, number>> ): Promise<void> =>
    {
        loading = true;

        const failure = await loadReviews( pages );

        loading = false;
        error = failure === "network" ? m.common_error_network() : failure?.message ?? null;
    };

    onMount( () =>
    {
        void load();
    } );
</script>

<P class="max-w-reading text-zinc-600 dark:text-zinc-400">{m.manage_reviews_lead()}</P>

{#if error}
    <div class="mt-4 grid justify-items-start gap-3">
        <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
            <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
            {error}
        </P>

        <Button class="gap-2" size="sm" color="alternative" disabled={loading} onclick={() => load()}>
            <Icon name="refresh" class="size-3.5" />
            {m.common_retry()}
        </Button>
    </div>
{/if}

{#if manager.reviews}
    <div class="mt-4 grid grid-cols-[minmax(0,1fr)] gap-6">
        <ReviewList
            title={m.manage_reviews_reports()}
            empty={m.manage_reviews_reports_empty()}
            page={manager.reviews.reports}
            {loading}
            decisions={REPORT_DECISIONS}
            review={( id, { status, trusted } ) => reviewReport( manager.key, id, status, trusted )}
            onread={( reports ) => load( { reports } )}
        />

        <ReviewList
            title={m.manage_reviews_trust()}
            empty={m.manage_reviews_trust_empty()}
            page={manager.reviews.trustRequests}
            {loading}
            decisions={TRUST_DECISIONS}
            review={( id, { status } ) => reviewTrustRequest( manager.key, id, status )}
            onread={( trustRequests ) => load( { trustRequests } )}
        />
    </div>
{:else if !error}
    <P class="mt-4 flex items-center gap-2 text-zinc-600 dark:text-zinc-400" role="status">
        <Spinner size="4" color="gray" />
        {m.manage_reviews_loading()}
    </P>
{/if}
