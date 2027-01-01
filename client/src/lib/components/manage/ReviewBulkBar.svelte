<script lang="ts">
    /**
     * Bar above the rows of a review queue: a box that selects the whole page and, once some items are selected, the
     * decisions that take them all, without trusting the links once Google suspects one of them. A decision is final, so it asks once more in place, with the number of items. The
     * API reviews one item a request, so they go one after the other and the bar counts them. The parent then tells the
     * outcome, since the rows go away (see ReviewList).
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import BulkActions from "./BulkActions.svelte";
    import { runInTurn } from "#lib/utils/bulk.js";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import type { SvelteSet } from "svelte/reactivity";
    import { formatNumber } from "#lib/utils/format.js";
    import type { ReviewItem } from "#lib/api/types.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { BulkOutcome } from "#lib/utils/bulk.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import type { ManageResult } from "#lib/api/manage.js";
    import type { ReviewDecision } from "#lib/config/manage.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";
    import { offerDecisions, isOutdatedRequest } from "#lib/utils/manage.js";

    let {
        items,
        selected,
        decisions,
        running = $bindable(),
        review,
        ondone
    }: {
        items: ReviewItem[];
        selected: SvelteSet<string>;
        decisions: ReviewDecision[];
        running: boolean;
        review: ( id: string, decision: ReviewDecision ) => Promise<ManageResult<ReviewItem>>;
        ondone: ( outcome: BulkOutcome<ReviewItem, ReviewItem>, decision: ReviewDecision, total: number ) => Promise<void>;
    } = $props();

    const allId = $props.id();
    const questionId = `${ allId }-question`;
    const scanNoteId = `${ allId }-scan-note`;

    let asked = $state.raw<ReviewDecision | null>( null );
    let bar = $state<HTMLElement | null>( null );
    let question = $state<HTMLElement | null>( null );
    let progress = $state( "" );

    const chosen = $derived( items.filter( ( item ) => selected.has( item.id ) ) );
    const isWholePage = $derived( chosen.length === items.length );
    const count = $derived( formatNumber( chosen.length ) );
    const holdsScan = $derived( chosen.some( ( item ) => "source" in item && item.source === "safe_browsing" ) );
    const holdsOutdated = $derived( chosen.some( isOutdatedRequest ) );
    const offered = $derived( offerDecisions( decisions, chosen ) );

    /**
     * Selects every item of the page, or none.
     *
     * @param isSelected Whether the items are selected.
     * @author Claude
     */
    const selectPage = ( isSelected: boolean ): void =>
    {
        selected.clear();

        if ( isSelected )
        {
            items.forEach( ( item ) => selected.add( item.id ) );
        }
    };

    /**
     * Asks once more, and moves the focus to the question, since the button pressed is gone.
     *
     * @param decision Decision the administrator chose.
     * @author Claude
     */
    const ask = async ( decision: ReviewDecision ): Promise<void> =>
    {
        asked = decision;
        await tick();
        question?.focus();
    };

    /**
     * Closes the question, with the selection kept.
     *
     * @author Claude
     */
    const cancel = (): void =>
    {
        asked = null;
        void focusAfterUpdate( allId );
    };

    /**
     * Takes the decision on every selected item, then hands the outcome to the parent.
     *
     * @param decision Decision confirmed.
     * @author Claude
     */
    const run = async ( decision: ReviewDecision ): Promise<void> =>
    {
        const targets = chosen;
        const total = formatNumber( targets.length );

        running = true;
        void tick().then( () => bar?.focus() );

        const outcome = await runInTurn(
            targets,
            ( item ) => review( item.id, decision ),
            ( item ) => item.link.slug,
            ( position ) => ( progress = m.manage_reviews_bulk_running( { position: formatNumber( position ), total } ) )
        );

        running = false;
        asked = null;
        selected.clear();
        await ondone( outcome, decision, targets.length );
    };

    const isPinned = $derived( chosen.length > 0 || running );

    $effect( () =>
    {
        if ( chosen.length === 0 && !running )
        {
            asked = null;
        }
    } );
</script>

<div
    bind:this={bar}
    class={[
        "flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-zinc-200 px-4 py-2 dark:border-zinc-800",
        isPinned && "sticky top-14 z-10 bg-white dark:bg-zinc-900"
    ]}
    data-top-bar={isPinned ? "" : undefined}
    role="group"
    tabindex="-1"
    aria-label={m.manage_reviews_bulk_title()}
>
    <Checkbox
        id={allId}
        classes={{ div: "min-h-11 font-normal sm:min-h-8.5" }}
        disabled={running}
        indeterminate={chosen.length > 0 && !isWholePage}
        bind:checked={() => isWholePage, selectPage}
    >
        {m.manage_bulk_all()}
    </Checkbox>

    {#if !running && chosen.length > 0 && !asked}
        <BulkActions
            label={m.manage_reviews_bulk_actions()}
            {count}
            actions={offered.map( ( decision ) => ( {
                label: decision.bulk.label(),
                icon: decision.icon,
                destructive: decision.destructive,
                run: () => void ask( decision )
            } ) )}
        />

        {#if holdsOutdated}
            <P class="w-full text-sm text-zinc-600 dark:text-zinc-400">{m.manage_reviews_bulk_outdated()}</P>
        {/if}
    {:else if !running && asked}
        {const decision = $derived( asked );}
        {const scanNote = $derived( holdsScan ? decision.scanNote?.() : undefined );}
        <div
            class="flex flex-wrap items-center gap-2 sm:ms-auto"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            aria-describedby={scanNote ? scanNoteId : undefined}
            bind:this={question}
            {@attach onEscape( cancel )}
        >
            <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50" id={questionId}>{decision.bulk.question( { count } )}</P>

            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={cancel}>{m.common_cancel()}</Button>

            <ConfirmButton label={decision.bulk.label()} icon={decision.icon} destructive={decision.destructive} {running} onclick={() => void run( decision )} />

            {#if scanNote}
                <P class="w-full text-sm text-zinc-600 dark:text-zinc-400" id={scanNoteId}>{scanNote}</P>
            {/if}
        </div>
    {/if}

    <div class="w-full empty:absolute" role="status">
        {#if running}
            <span class="flex min-h-11 items-center gap-2 text-sm text-zinc-600 tabular-nums sm:min-h-8.5 dark:text-zinc-400">
                <Spinner size="4" color="gray" />
                {progress}
            </span>
        {/if}
    </div>
</div>
