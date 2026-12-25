<script lang="ts">
    /**
     * First step: the addresses to shorten. An address is added with the field at the top. A paste adds one row per
     * line at once, as does a valid address pasted in the empty field, and an address still typed in the field joins
     * the list when the reader continues, so nothing they wrote is lost. The addresses beyond the limit stay in that
     * field, which waits for a free row or for the next submission. Removing an address, or all of them, can be undone.
     * The empty row is offered only under a list, since the field above already plays its part before. The short link
     * prefix depends on the host serving the site, so it is read once mounted. Its frame is hand-written: the Flowbite
     * card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { tick, onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import AddressRow from "./AddressRow.svelte";
    import Kbd from "flowbite-svelte/Kbd.svelte";
    import StepHeader from "./StepHeader.svelte";
    import * as m from "#lib/locales/messages.js";
    import { slugHint } from "#lib/utils/limits.js";
    import ClosedNotice from "./ClosedNotice.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { isSingular } from "#lib/utils/format.js";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import { shortUrlPrefix } from "#lib/utils/links.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { continueToOptions } from "#lib/utils/history.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { completeScheme, findAddressProblem } from "#lib/utils/url.js";

    const stepId = $props.id();
    const undoId = `${ stepId }-undo`;
    const clearId = `${ stepId }-clear`;
    const pasteId = `${ stepId }-paste`;

    let list = $state<HTMLElement | null>( null );
    let prefix = $state( "/redirect/" );
    let skipped = $state( 0 );

    const hasDraft = $derived( shortener.draft.trim() !== "" );
    const isFull = $derived( shortener.remaining === 0 );
    const hasTypedAddress = $derived( shortener.rows.some( ( row ) => row.url.trim() !== "" ) );
    const showProblemCount = $derived( shortener.invalidRows.length > 0 && ( shortener.attempted || hasTypedAddress ) );
    const countLabel = $derived(
        isSingular( shortener.rows.length )
            ? m.addresses_count_one( { count: shortener.rows.length, max: access.limits.batchSize } )
            : m.addresses_count_other( { count: shortener.rows.length, max: access.limits.batchSize } )
    );
    const problemLabel = $derived(
        isSingular( shortener.invalidRows.length )
            ? m.addresses_problems_one( { count: shortener.invalidRows.length } )
            : m.addresses_problems_other( { count: shortener.invalidRows.length } )
    );

    onMount( () =>
    {
        prefix = shortUrlPrefix();
    } );

    const addDraft = ( text: string ) =>
    {
        skipped = shortener.addAddresses( text );
    };

    /**
     * Empties the list, along with the count of the lines left out of it, and moves the focus to the button that
     * brings it back.
     *
     * @author Claude
     */
    const clear = (): void =>
    {
        skipped = 0;
        shortener.clearRows();
        void focusAfterUpdate( undoId );
    };

    /**
     * Removes an address, after which the count of the lines left out no longer describes the list. The focus
     * goes to the same button of the next row, or to the field above the list once it is empty.
     *
     * @param id Identifier of the row.
     * @author Claude
     */
    const remove = async ( id: number ): Promise<void> =>
    {
        const position = shortener.rows.findIndex( ( row ) => row.id === id );

        skipped = 0;
        shortener.removeRow( id );
        await tick();

        const buttons = list?.querySelectorAll<HTMLElement>( "[data-remove-address]" ) ?? [];
        const next = buttons[ Math.min( position, buttons.length - 1 ) ] ?? document.getElementById( pasteId );

        next?.focus();
    };

    /**
     * Brings back what was removed, and moves the focus to the button that empties the list.
     *
     * @author Claude
     */
    const undo = (): void =>
    {
        shortener.restoreRows();
        void focusAfterUpdate( clearId );
    };

    /**
     * Adds the address left in the field, then goes to the options, or moves the focus to the first field to fix. When
     * the list has just run out of room, the step stays, so the reader learns that some addresses wait in the field.
     *
     * @author Claude
     */
    const next = async (): Promise<void> =>
    {
        if ( hasDraft && !isFull )
        {
            addDraft( shortener.draft );

            if ( skipped > 0 )
            {
                return;
            }
        }

        continueToOptions();
        await tick();
        list?.querySelector<HTMLElement>( "[aria-invalid=true]" )?.focus();
    };

    const onkeydown = ( event: KeyboardEvent ) =>
    {
        if ( event.key === "Enter" )
        {
            event.preventDefault();
            addDraft( shortener.draft );
        }
    };

    const onpaste = ( event: ClipboardEvent ) =>
    {
        const text = event.clipboardData?.getData( "text" ) ?? "";
        const isAddress = findAddressProblem( completeScheme( text ), "" ) === null;

        if ( text.trim().includes( "\n" ) || ( isAddress && !hasDraft ) )
        {
            event.preventDefault();
            addDraft( text );
        }
    };
</script>

<StepHeader
    step="addresses"
    keyword={m.addresses_keyword()}
    tone="sunrise"
    title={m.addresses_title()}
    lead={m.addresses_lead()}
/>

<ClosedNotice />

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-label={m.addresses_region()}
>
    <div class="border-b border-zinc-200 p-4 dark:border-zinc-800">
        <Label class="mb-1.5" for={pasteId}>{m.addresses_paste_label()}</Label>

        <div class="flex gap-2">
            <Input
                id={pasteId}
                class="font-sans"
                inputmode="url"
                autocapitalize="none"
                autocomplete="off"
                spellcheck={false}
                bind:value={shortener.draft}
                {onkeydown}
                {onpaste}
                placeholder={m.addresses_paste_placeholder()}
            />

            <Button class="shrink-0 gap-2" color="alternative" disabled={isFull} onclick={() => addDraft( shortener.draft )}>
                {m.addresses_add()}
                <Kbd class="hidden px-1.5 py-0.5 text-xs sm:inline" aria-hidden="true">{m.addresses_add_key()}</Kbd>
            </Button>
        </div>
    </div>

    {#if shortener.rows.length > 0}
        <div
            class="hidden border-b border-zinc-200 px-4 py-2.5 text-sm font-medium text-zinc-600 lg:grid lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)_2.25rem] lg:gap-3 dark:border-zinc-800 dark:text-zinc-400"
            aria-hidden="true"
        >
            <span>{m.addresses_column_url()}</span>

            <span>{m.common_slug()}</span>
        </div>

        <ul bind:this={list}>
            {#each shortener.rows as row, index ( row.id )}
                <AddressRow
                    bind:row={shortener.rows[ index ]}
                    position={index + 1}
                    {prefix}
                    revealed={shortener.attempted}
                    onremove={() => void remove( row.id )}
                />
            {/each}
        </ul>
    {:else}
        <P class="px-4 py-10 text-center text-zinc-600 dark:text-zinc-400">{m.addresses_empty()}</P>
    {/if}

    <div class="flex flex-wrap items-center gap-2 px-4 py-3 text-sm text-zinc-600 dark:text-zinc-400">
        {#if shortener.rows.length > 0}
            <Button class="gap-2" size="sm" color="alternative" disabled={isFull} onclick={() => shortener.addEmptyRow()}>
                <Icon name="add" />
                {m.addresses_add_row()}
            </Button>
        {/if}

        <span class="ms-auto flex flex-wrap justify-end gap-x-3" role="status">
            <span>{countLabel}</span>

            {#if showProblemCount}
                <span class="text-red-700 dark:text-red-400">{problemLabel}</span>
            {/if}
        </span>
    </div>
</section>

<div class="mt-3.5 flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
    <div class="grid gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
        <span class="flex items-start gap-1.5"><Icon name="lines" class="mt-0.75 size-3.5 shrink-0" /><span class="text-pretty">{m.addresses_hint_lines()}</span></span>

        <span class="flex items-start gap-1.5"><Icon name="text" class="mt-0.75 size-3.5 shrink-0" /><span class="text-pretty">{slugHint()}</span></span>

        <div role="status">
            {#if skipped > 0}
                <span class="font-medium text-zinc-950 dark:text-zinc-50">
                    {isSingular( skipped )
                        ? m.addresses_skipped_one( { count: skipped, max: access.limits.batchSize } )
                        : m.addresses_skipped_other( { count: skipped, max: access.limits.batchSize } )}
                </span>
            {/if}
        </div>
    </div>

    <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 max-sm:flex-col-reverse max-sm:items-stretch">
        {#if shortener.rows.length > 0}
            <Button id={clearId} color="alternative" onclick={clear}>{m.addresses_clear()}</Button>
        {/if}

        {#if shortener.removedRows.length > 0}
            <P class="flex items-center gap-2 text-sm text-zinc-600 max-sm:justify-between dark:text-zinc-400" role="status">
                {isSingular( shortener.removedRows.length ) ? m.addresses_removed() : m.addresses_cleared()}
                <Button
                    id={undoId}
                    class="min-h-11 sm:min-h-0"
                    size="xs"
                    color="alternative"
                    onclick={undo}
                >
                    {m.addresses_undo()}
                </Button>
            </P>
        {/if}

        <Button
            class={`gap-2 ${ GLOW_BUTTON }`}
            color="primary"
            shadow
            disabled={shortener.rows.length === 0 && !hasDraft}
            onclick={next}
        >
            {m.addresses_continue()}
            <Icon name="forward" />
        </Button>
    </div>
</div>
