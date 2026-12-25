<script lang="ts">
    /**
     * One kind of review, the reports or the trust requests: its title with the number waiting, then a row each, by page.
     * Once a row is reviewed it goes away, so the title takes the focus and a line under it tells the outcome, and the next
     * items of the queue move up.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import ReviewRow from "./ReviewRow.svelte";
    import PageFooter from "./PageFooter.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import type { ManageResult } from "#lib/api/manage.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import type { ReviewDecision } from "#lib/config/manage.js";
    import type { Page, LinkReport, TrustRequest } from "#lib/api/types.js";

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
        page: Page<TrustRequest | LinkReport>;
        loading: boolean;
        decisions: ReviewDecision[];
        review: ( id: string, decision: ReviewDecision ) => Promise<ManageResult<TrustRequest>>;
        onread: ( pageNumber: number ) => Promise<void>;
    } = $props();

    const titleId = $props.id();

    const hasOtherPages = $derived( page.total > page.items.length );

    let outcome = $state<{ text: string; failed: boolean } | null>( null );

    /**
     * Takes the reviewed row out of the queue, tells its outcome, then reads the page again when others follow it.
     *
     * @param answer Report or request as the API answered it.
     * @param decision Decision taken.
     * @author Claude
     */
    const close = async ( answer: TrustRequest, decision: ReviewDecision ): Promise<void> =>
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
            {/if}
        </div>
    </div>

    {#if page.items.length === 0}
        <P class="px-4 py-6 text-zinc-600 dark:text-zinc-400">{hasOtherPages ? m.manage_reviews_loading() : empty}</P>
    {:else}
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
            {#each page.items as item ( item.id )}
                <ReviewRow
                    {item}
                    {decisions}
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
            disabled={loading}
            countsLinks={false}
            onturn={( pageNumber ) => void onread( pageNumber )}
        />
    {/if}
</section>
