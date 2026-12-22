<script lang="ts">
    /**
     * Bar above the links of the administrator's search: a box that selects the whole page and, once some links are
     * selected, the actions that take them all: enable, disable or delete. The API changes one link a request, so they
     * go one after the other. Disabling and deleting ask once more in place, with the number of links. The outcome says
     * how many links changed and names those the API refused, with its reason, such as a link waiting for the review of a
     * report. It stays in view once a deletion left the page empty, and the results take the focus then.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import type { SvelteSet } from "svelte/reactivity";
    import { formatNumber } from "#lib/utils/format.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { deleteLink, setLinkEnabled } from "#lib/api/manage.js";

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
    let question = $state<HTMLElement | null>( null );
    let running = $state( false );
    let outcome = $state<{ text: string; hasChanged: boolean; refusals: { reason: string; slugs: string }[] } | null>( null );

    const chosen = $derived( links.filter( ( link ) => selected.has( link.id ) ) );
    const isWholePage = $derived( chosen.length === links.length );
    const count = $derived( formatNumber( chosen.length ) );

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
     * Runs an action on one link and shows the result in the list. A deleted link leaves it once the page is read again.
     *
     * @param action Action to run.
     * @param link Link of the selection.
     * @returns Why it was refused, or `null` once done.
     * @author Claude
     */
    const apply = async ( action: BulkAction, link: Link ): Promise<string | null> =>
    {
        const result = action === "delete"
            ? await deleteLink( link.id, manager.key )
            : await setLinkEnabled( link.id, manager.key, action === "enable" );

        if ( !result.ok )
        {
            return result.error === "network" ? m.common_error_network() : result.error.message;
        }

        if ( result.data )
        {
            manager.updateResult( result.data );
        }
        else
        {
            manager.forgetLink( link.id );
        }

        return null;
    };

    /**
     * Runs an action on the selected links, one after the other, then tells the outcome. The links the API refused stay
     * selected, unless the page is read again after a deletion.
     *
     * @param action Action to run.
     * @author Claude
     */
    const run = async ( action: BulkAction ): Promise<void> =>
    {
        const targets = chosen;
        const refusals: { reason: string; slugs: string[] }[] = [];
        let changed = 0;

        running = true;
        outcome = null;

        for ( const link of targets )
        {
            const reason = await apply( action, link );

            if ( reason === null )
            {
                changed++;
                selected.delete( link.id );
                continue;
            }

            const known = refusals.find( ( refusal ) => refusal.reason === reason );

            if ( known )
            {
                known.slugs.push( link.slug );
            }
            else
            {
                refusals.push( { reason, slugs: [ link.slug ] } );
            }
        }

        const total = formatNumber( targets.length );
        const done = formatNumber( changed );

        if ( action === "delete" )
        {
            await ondeleted();
        }

        running = false;
        asked = null;
        outcome = {
            text: action === "delete" ? m.manage_bulk_deleted( { done, total } ) : m.manage_bulk_changed( { done, total } ),
            hasChanged: changed > 0,
            refusals: refusals.map( ( { reason, slugs } ) => ( { reason, slugs: slugs.join( ", " ) } ) )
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

    $effect( () =>
    {
        if ( chosen.length === 0 && !running )
        {
            asked = null;
        }
    } );
</script>

<div class={[ "flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-zinc-200 px-4 py-2 dark:border-zinc-800", links.length === 0 && !outcome && "hidden" ]}>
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

    {#if chosen.length > 0 && !asked}
        <div class="flex flex-wrap items-center gap-2 sm:ms-auto" role="group" aria-label={m.manage_bulk_actions()}>
            <span class="me-1 text-sm text-zinc-600 tabular-nums dark:text-zinc-400">{m.manage_bulk_selected( { count } )}</span>

            <Button class="min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" disabled={running} onclick={() => void run( "enable" )}>
                {#if running}
                    <Spinner size="4" color="gray" />
                {:else}
                    <Icon name="check" class="size-3.5" />
                {/if}

                {m.manage_bulk_enable()}
            </Button>

            <Button class="min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" disabled={running} onclick={() => void ask( "disable" )}>
                <Icon name="lock" class="size-3.5" />
                {m.manage_bulk_disable()}
            </Button>

            <Button
                class={`min-h-11 gap-1.5 sm:min-h-0 ${ DANGER_BUTTON }`}
                size="xs"
                color="alternative"
                disabled={running}
                onclick={() => void ask( "delete" )}
            >
                <Icon name="trash" class="size-3.5" />
                {m.manage_bulk_delete()}
            </Button>
        </div>
    {:else if asked}
        {@const action = asked}
        <div
            class="flex flex-wrap items-center gap-2 sm:ms-auto"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            bind:this={question}
        >
            <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50" id={questionId}>
                {action === "delete" ? m.manage_bulk_delete_question( { count } ) : m.manage_bulk_disable_question( { count } )}
            </P>

            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" disabled={running} onclick={cancel}>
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

    <div class="w-full empty:hidden" role="status">
        {#if outcome}
            <P class="flex items-start gap-1.5 text-sm text-zinc-950 dark:text-zinc-50">
                <Icon
                    name={outcome.hasChanged ? "check" : "error"}
                    class={`mt-0.5 size-3.5 shrink-0 ${ outcome.hasChanged ? "text-primary-700 dark:text-primary-400" : "text-red-700 dark:text-red-400" }`}
                />
                {outcome.text}
            </P>

            {#each outcome.refusals as { reason, slugs } ( reason )}
                <P class="mt-1 flex items-start gap-1.5 text-sm wrap-anywhere text-red-700 dark:text-red-400">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {m.manage_bulk_refused( { slugs, reason } )}
                </P>
            {/each}
        {/if}
    </div>
</div>
