<script lang="ts">
    /**
     * One kind of review, the reports or the trust requests: its title with the number waiting, then a row each, by
     * page. Once a row is reviewed it goes away, so the title takes the focus and a line under it tells the outcome,
     * and the next items of the queue move up. From two rows, a bar above them takes one decision on several at once
     * (see ReviewBulkBar): the line then counts them and names the links the API refused, with its reason.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import ReviewRow from "./ReviewRow.svelte";
    import PageFooter from "./PageFooter.svelte";
    import * as m from "#lib/locales/messages.js";
    import { SvelteSet } from "svelte/reactivity";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import ReviewBulkBar from "./ReviewBulkBar.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import type { BulkOutcome } from "#lib/utils/bulk.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import type { ManageResult } from "#lib/api/manage.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import type { Page, ReviewItem } from "#lib/api/types.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import type { ReviewDecision } from "#lib/config/manage.js";

    let {
        title,
        empty,
        page,
        loading,
        decisions,
        review,
        onread
    }: {
        title: string;
        empty: string;
        page: Page<ReviewItem>;
        loading: boolean;
        decisions: ReviewDecision[];
        review: ( id: string, decision: ReviewDecision ) => Promise<ManageResult<ReviewItem>>;
        onread: ( pageNumber: number ) => Promise<void>;
    } = $props();

    const titleId = $props.id();

    const hasOtherPages = $derived( page.total > page.items.length );

    let outcome = $state<{ text: string; failed: boolean; refusals?: { reason: string; slugs: string }[] } | null>( null );
    let running = $state( false );

    const selected = new SvelteSet<string>();

    /**
     * Takes the reviewed row out of the queue, tells its outcome, then reads the page again when others follow it.
     *
     * @param answer Report or request as the API answered it.
     * @param decision Decision taken.
     * @author Claude
     */
    const close = async ( answer: ReviewItem, decision: ReviewDecision ): Promise<void> =>
    {
        manager.closeReview( answer.id, answer.link );
        outcome = { text: decision.done( { slug: answer.link.slug } ), failed: false };
        await focusAfterUpdate( titleId );

        if ( hasOtherPages )
        {
            await onread( page.page );
        }
    };

    /**
     * Takes the items reviewed at once out of the queue, reads the page again when others follow them or some were
     * refused, then tells the outcome.
     *
     * @param result Items reviewed and refusals.
     * @param decision Decision taken.
     * @param total Number of items selected.
     * @author Claude
     */
    const closeAll = async (
        result: BulkOutcome<ReviewItem, ReviewItem>,
        decision: ReviewDecision,
        total: number
    ): Promise<void> =>
    {
        const { done, refusals } = result;

        done.forEach( ( { data } ) => manager.closeReview( data.id, data.link ) );

        if ( hasOtherPages || refusals.length > 0 )
        {
            await onread( page.page );
        }

        outcome = {
            text: decision.bulk.done( { done: formatNumber( done.length ), total: formatNumber( total ) } ),
            failed: done.length === 0,
            refusals
        };
        await focusAfterUpdate( titleId );
    };

    /**
     * Reads the queue again once the API says an item is gone or already reviewed, and tells why.
     *
     * @param reason Message of the API.
     * @author Claude
     */
    const refresh = async ( reason: string ): Promise<void> =>
    {
        await onread( page.page );
        outcome = { text: reason, failed: true };
        await focusAfterUpdate( titleId );
    };

    /**
     * Turns the page of the queue, then moves the focus to its title.
     *
     * @param pageNumber Page chosen, from 1.
     * @author Claude
     */
    const turn = async ( pageNumber: number ): Promise<void> =>
    {
        await onread( pageNumber );
        await focusAfterUpdate( titleId );
    };
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading
            class="flex items-center gap-2 text-base font-semibold text-zinc-950 dark:text-zinc-50"
            tag="h2"
            id={titleId}
            tabindex={-1}
        >
            {title}
            <Badge class={NEUTRAL_BADGE} color="gray" rounded>{formatNumber( page.total )}</Badge>
        </Heading>

        <div role="status">
            {#if outcome}
                <P class="mt-1.5 flex items-start gap-1.5 text-sm text-zinc-950 dark:text-zinc-50">
                    <Icon
                        name={outcome.failed ? "error" : "check"}
                        class={`mt-0.5 size-3.5 shrink-0 ${ outcome.failed ? "text-red-700 dark:text-red-400" : "text-primary-700 dark:text-primary-400" }`}
                    />
                    {outcome.text}
                </P>

                {#each outcome.refusals ?? [] as { reason, slugs } ( reason )}
                    <P class="mt-1 flex items-start gap-1.5 text-sm wrap-anywhere text-red-700 dark:text-red-400">
                        <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                        {m.manage_bulk_refused( { slugs, reason } )}
                    </P>
                {/each}
            {/if}
        </div>
    </div>

    {#if page.items.length > 1 || running}
        <ReviewBulkBar items={page.items} {selected} {decisions} bind:running {review} ondone={closeAll} />
    {/if}

    {#if page.items.length === 0}
        <P class="px-4 py-6 text-zinc-600 dark:text-zinc-400">{hasOtherPages ? m.manage_reviews_loading() : empty}</P>
    {:else}
        <ul class={[ "divide-y divide-zinc-200 dark:divide-zinc-800", running && "opacity-60" ]} inert={running}>
            {#each page.items as item ( item.id )}
                <ReviewRow
                    {item}
                    {decisions}
                    selected={page.items.length > 1 ? selected : null}
                    review={( decision ) => review( item.id, decision )}
                    ondone={close}
                    onstale={refresh}
                />
            {/each}
        </ul>
    {/if}

    {#if hasOtherPages}
        <PageFooter
            results={page}
            disabled={loading || running}
            countsLinks={false}
            onturn={turn}
        />
    {/if}
</section>
