<script lang="ts">
    /**
     * Bar above the links of the administrator's search: a box that selects the whole page and, once some links are
     * selected, the actions that take them all: enable, disable or delete. The API changes one link a request, so they
     * go one after the other, and the bar counts them. Disabling and deleting ask once more in place, with the number
     * of links. The outcome says how many links changed and names those the API refused, with its reason, such as a
     * link waiting for the review of a report. Links just disabled can be enabled again from there. The outcome stays
     * in view once a deletion left the page empty, and the results take the focus then.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import BulkActions from "./BulkActions.svelte";
    import { runInTurn } from "#lib/utils/bulk.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import type { SvelteSet } from "svelte/reactivity";
    import { formatNumber } from "#lib/utils/format.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import type { ManageResult } from "#lib/api/manage.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { deleteLink, setLinkEnabled } from "#lib/api/manage.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";

    let {
        links,
        selected,
        resultsId,
        ondeleted
    }: { links: Link[]; selected: SvelteSet<string>; resultsId: string; ondeleted: () => Promise<void> } = $props();

    type BulkAction = "enable" | "disable" | "delete";

    const allId = $props.id();
    const questionId = `${ allId }-question`;

    let asked = $state<"disable" | "delete" | null>( null );
    let bar = $state<HTMLElement | null>( null );
    let question = $state<HTMLElement | null>( null );
    let running = $state( false );
    let progress = $state( "" );
    let outcome = $state<{ text: string; hasChanged: boolean; undoable: Link[]; refusals: { reason: string; slugs: string }[] } | null>( null );

    const chosen = $derived( links.filter( ( link ) => selected.has( link.id ) ) );
    const isWholePage = $derived( chosen.length === links.length );
    const count = $derived( formatNumber( chosen.length ) );

    /**
     * Wording of each action while it runs, with the position of the link, and once done, with the number of links.
     *
     * @author Claude
     */
    const TEXTS = {
        enable: { running: m.manage_bulk_enabling, done: m.manage_bulk_enabled },
        delete: { running: m.manage_bulk_deleting, done: m.manage_bulk_deleted },
        disable: { running: m.manage_bulk_disabling, done: m.manage_bulk_disabled }
    };

    /**
     * Selects every link of the page, or none.
     *
     * @param isSelected Whether the links are selected.
     * @author Claude
     */
    const selectPage = ( isSelected: boolean ): void =>
    {
        outcome = null;
        selected.clear();

        if ( isSelected )
        {
            links.forEach( ( link ) => selected.add( link.id ) );
        }
    };

    /**
     * Runs an action on one link and shows the result in the list. A deleted link leaves it once the page is read
     * again.
     *
     * @param action Action to run.
     * @param link Link of the selection.
     * @returns The answer of the API.
     * @author Claude
     */
    const apply = async ( action: BulkAction, link: Link ): Promise<ManageResult<Link | undefined>> =>
    {
        const result: ManageResult<Link | undefined> = action === "delete"
            ? await deleteLink( link.id, manager.key )
            : await setLinkEnabled( link.id, manager.key, action === "enable" );

        if ( !result.ok )
        {
            return result;
        }

        selected.delete( link.id );

        if ( result.data )
        {
            manager.updateResult( result.data );
        }
        else
        {
            manager.forgetLink( link.id );
        }

        return result;
    };

    /**
     * Runs an action on links, one after the other, then tells the outcome. The links the API refused stay
     * selected, unless the page is read again after a deletion. Only the links that were enabled can be enabled
     * again after a disabling: one closed before, such as after a report, stays closed.
     *
     * @param action Action to run.
     * @param targets Links it takes, the selected ones by default.
     * @author Claude
     */
    const run = async ( action: BulkAction, targets: Link[] = chosen ): Promise<void> =>
    {
        const total = formatNumber( targets.length );

        running = true;
        outcome = null;
        void tick().then( () => bar?.focus() );

        const { done, refusals } = await runInTurn(
            targets,
            ( link ) => apply( action, link ),
            ( link ) => link.slug,
            ( position ) => ( progress = TEXTS[ action ].running( { position: formatNumber( position ), total } ) )
        );

        const changed = done.map( ( { item } ) => item );

        if ( action === "delete" )
        {
            await ondeleted();
        }

        running = false;
        asked = null;
        outcome = {
            text: TEXTS[ action ].done( { done: formatNumber( changed.length ), total } ),
            hasChanged: changed.length > 0,
            undoable: action === "disable" ? changed.filter( ( link ) => link.enabled ) : [],
            refusals
        };

        await focusAfterUpdate( links.length > 0 ? allId : resultsId );
    };

    /**
     * Asks once more, and moves the focus to the question, since the button pressed is gone.
     *
     * @param action Action the administrator chose.
     * @author Claude
     */
    const ask = async ( action: "disable" | "delete" ): Promise<void> =>
    {
        outcome = null;
        asked = action;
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
        links.length === 0 && !outcome && "hidden",
        isPinned && "sticky top-14 z-10 bg-white dark:bg-zinc-900"
    ]}
    data-top-bar={isPinned ? "" : undefined}
    role="group"
    tabindex="-1"
    aria-label={m.manage_bulk_title()}
>
    {#if links.length > 0}
        <Checkbox
            id={allId}
            classes={{ div: "min-h-11 font-normal sm:min-h-8.5" }}
            disabled={running}
            indeterminate={chosen.length > 0 && !isWholePage}
            bind:checked={() => isWholePage, selectPage}
        >
            {m.manage_bulk_all()}
        </Checkbox>
    {/if}

    {#if !running && chosen.length > 0 && !asked}
        <BulkActions
            label={m.manage_bulk_actions()}
            {count}
            actions={[
                { label: m.manage_bulk_enable(), icon: "check", run: () => void run( "enable" ) },
                { label: m.manage_bulk_disable(), icon: "lock", run: () => void ask( "disable" ) },
                { label: m.manage_bulk_delete(), icon: "trash", destructive: true, run: () => void ask( "delete" ) }
            ]}
        />
    {:else if !running && asked}
        {const action = $derived( asked );}
        <div
            class="flex flex-wrap items-center gap-2 sm:ms-auto"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            bind:this={question}
            {@attach onEscape( cancel )}
        >
            <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50" id={questionId}>
                {action === "delete" ? m.manage_bulk_delete_question( { count } ) : m.manage_bulk_disable_question( { count } )}
            </P>

            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={cancel}>
                {m.common_cancel()}
            </Button>

            <ConfirmButton
                label={action === "delete" ? m.manage_action_delete_confirm() : m.manage_bulk_disable_confirm()}
                icon={action === "delete" ? "trash" : "lock"}
                destructive={action === "delete"}
                {running}
                onclick={() => void run( action )}
            />
        </div>
    {/if}

    <div class="w-full empty:absolute" role="status">
        {#if running}
            <span class="flex min-h-11 items-center gap-2 text-sm text-zinc-600 tabular-nums sm:min-h-8.5 dark:text-zinc-400">
                <Spinner size="4" color="gray" />
                {progress}
            </span>
        {:else if outcome}
            <P class="flex items-start gap-1.5 text-sm text-zinc-950 dark:text-zinc-50">
                <Icon
                    name={outcome.hasChanged ? "check" : "error"}
                    class={`mt-0.5 size-3.5 shrink-0 ${ outcome.hasChanged ? "text-primary-700 dark:text-primary-400" : "text-red-700 dark:text-red-400" }`}
                />
                {outcome.text}
            </P>

            {#if outcome.undoable.length > 0}
                {const disabled = $derived( outcome.undoable );}
                <Button class="mt-1.5 min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" onclick={() => void run( "enable", disabled )}>
                    <Icon name="refresh" class="size-3.5" />
                    {m.manage_bulk_enable_again()}
                </Button>
            {/if}

            {#each outcome.refusals as { reason, slugs } ( reason )}
                <P class="mt-1 flex items-start gap-1.5 text-sm wrap-anywhere text-red-700 dark:text-red-400">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {m.manage_bulk_refused( { slugs, reason } )}
                </P>
            {/each}
        {/if}
    </div>
</div>
