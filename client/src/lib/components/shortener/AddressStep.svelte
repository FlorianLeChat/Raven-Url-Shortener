<script lang="ts">
    /**
     * First step: the addresses to shorten. An address is added with the field at the top. A paste adds one row per
     * line at once, as does a valid address pasted in the empty field, and an address still typed in the field joins
     * the list when the reader continues, so nothing they wrote is lost. The addresses beyond the limit stay in that
     * field, which waits for a free row or for the next submission. Removing an address, or all of them, can be undone.
     * The empty row is offered only under a list, since the field above already plays its part before. The short link
     * prefix depends on the host serving the site, so it is read once mounted. Once there is an address, a second button
     * creates the links without the options step, unless the reader already changed an option. Under 640px the button to
     * the options sits in a bar pinned to the bottom, since ten addresses make a page several screens long.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { tick, onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import AddressRow from "./AddressRow.svelte";
    import Kbd from "flowbite-svelte/Kbd.svelte";
    import StepHeader from "./StepHeader.svelte";
    import * as m from "#lib/locales/messages.js";
    import ClosedNotice from "./ClosedNotice.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { isSingular } from "#lib/utils/format.js";
    import { CONSENT_ID } from "#lib/config/legal.js";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import { shortUrlPrefix } from "#lib/utils/links.js";
    import { consent } from "#lib/state/consent.svelte.js";
    import { createLinks } from "#lib/utils/create-links.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { continueToOptions } from "#lib/utils/history.js";
    import UnavailableNotice from "./UnavailableNotice.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import RavenSticker from "#lib/components/ui/RavenSticker.svelte";
    import LegalConsent from "#lib/components/legal/LegalConsent.svelte";
    import { completeScheme, findAddressProblem } from "#lib/utils/url.js";

    const stepId = $props.id();
    const undoId = `${ stepId }-undo`;
    const clearId = `${ stepId }-clear`;
    const pasteId = `${ stepId }-paste`;
    const missingId = `${ stepId }-missing`;

    let list = $state<HTMLElement | null>( null );
    let prefix = $state( "/redirect/" );
    let skipped = $state( 0 );
    let isMissing = $state( false );
    let asksConsent = $state( false );

    const hasDraft = $derived( shortener.draft.trim() !== "" );
    const isFull = $derived( shortener.remaining === 0 );
    const canSkipOptions = $derived( ( hasDraft || shortener.rows.length > 0 ) && access.canCreate && !access.isDown && !shortener.hasOptions );
    const needsAddress = $derived( isMissing && !hasDraft && shortener.rows.length === 0 );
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

    const bandClass = $derived( [
        "rounded-none bg-zinc-50 text-zinc-900 dark:bg-zinc-950/60 dark:text-zinc-100",
        shortener.rows.length > 0
            ? "border-b border-zinc-200 dark:border-zinc-800"
            : "grid min-h-41 place-items-center rounded-b-xl"
    ].join( " " ) );

    onMount( () =>
    {
        prefix = shortUrlPrefix();
        consent.sync();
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
     * Adds the address left in the field to the list. When the list has just run out of room, the step stays, so the
     * reader learns that some addresses wait in the field. Without any address, the field says that one is needed.
     *
     * @returns Whether the reader can go on with the list.
     * @author Claude
     */
    const gatherAddresses = (): boolean =>
    {
        isMissing = shortener.rows.length === 0 && !hasDraft;

        if ( isMissing )
        {
            document.getElementById( pasteId )?.focus();

            return false;
        }

        if ( hasDraft && !isFull )
        {
            addDraft( shortener.draft );

            return skipped === 0;
        }

        return true;
    };

    /**
     * Goes to the options, or moves the focus to the first field to fix.
     *
     * @author Claude
     */
    const next = async (): Promise<void> =>
    {
        if ( gatherAddresses() )
        {
            continueToOptions();
            await tick();
            list?.querySelector<HTMLElement>( "[aria-invalid=true]" )?.focus();
        }
    };

    /**
     * Creates the links with the options as they start, without going through them. It moves the focus to the first field
     * to fix, then to the acceptance of the legal documents, which shows only for a reader who has yet to give it.
     *
     * @param event Click on the button.
     * @author Claude
     */
    const createNow = async ( event: MouseEvent ): Promise<void> =>
    {
        const origin = ( event.currentTarget as HTMLElement ).getBoundingClientRect();

        if ( !gatherAddresses() )
        {
            return;
        }

        shortener.attempted = true;

        if ( !shortener.canContinue )
        {
            await tick();
            list?.querySelector<HTMLElement>( "[aria-invalid=true]" )?.focus();
        }
        else if ( consent.accepted )
        {
            await createLinks( origin );
        }
        else
        {
            asksConsent = true;
            await focusAfterUpdate( CONSENT_ID );
        }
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

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-label={m.addresses_region()}
    inert={shortener.submitting}
>
    <div class="border-b border-zinc-200 p-4 dark:border-zinc-800">
        <Label class="mb-1.5" for={pasteId}>{m.addresses_paste_label()}</Label>

        <div class="flex flex-wrap gap-2">
            <div class="min-w-40 flex-1">
                <Input
                    id={pasteId}
                    class="font-sans"
                    color={needsAddress ? "red" : "default"}
                    inputmode="url"
                    autocapitalize="none"
                    autocomplete="off"
                    spellcheck={false}
                    aria-invalid={needsAddress}
                    aria-describedby={missingId}
                    bind:value={shortener.draft}
                    {onkeydown}
                    {onpaste}
                    placeholder={m.addresses_paste_placeholder()}
                />
            </div>

            <Button class="shrink-0 gap-2" color="alternative" disabled={isFull} onclick={() => addDraft( shortener.draft )}>
                {m.addresses_add()}
                <Kbd class="hidden px-1.5 py-0.5 text-xs sm:inline" aria-hidden="true">{m.addresses_add_key()}</Kbd>
            </Button>
        </div>

        <Helper class="mt-1.5 text-red-700 empty:absolute dark:text-red-400" id={missingId} aria-live="polite">
            {#if needsAddress}{m.addresses_problem_empty()}{/if}
        </Helper>
    </div>

    <div role="status">
        {#if access.isDown}
            <UnavailableNotice text={m.addresses_unavailable_text()} focusId={pasteId} class={bandClass} />
        {:else if !access.canCreate}
            <ClosedNotice class={bandClass} />
        {/if}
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
    {:else if access.canCreate && !access.isDown}
        <div class="grid justify-items-center gap-3 px-4 py-8">
            <RavenSticker class="h-16 opacity-90" />

            <P class="text-center text-zinc-600 dark:text-zinc-400">{m.addresses_empty()}</P>
        </div>
    {/if}

    <div class={[ "flex flex-wrap items-center gap-2 px-4 text-sm text-zinc-600 dark:text-zinc-400", shortener.rows.length > 0 && "py-3" ]}>
        {#if shortener.rows.length > 0}
            <Button class="gap-2" size="sm" color="alternative" disabled={isFull} onclick={() => shortener.addEmptyRow()}>
                <Icon name="add" />
                {m.addresses_add_row()}
            </Button>
        {/if}

        <span class="ms-auto flex flex-wrap justify-end gap-x-3" role="status">
            {#if shortener.rows.length > 0}
                <span>{countLabel}</span>
            {/if}

            {#if showProblemCount}
                <span class="text-red-700 dark:text-red-400">{problemLabel}</span>
            {/if}
        </span>
    </div>
</section>

<div class="mt-3.5 flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
    <div class="grid gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
        <span class="flex items-start gap-1.5"><Icon name="lines" class="mt-0.75 size-3.5 shrink-0" /><span class="text-pretty">{m.addresses_hint_lines()}</span></span>

        {#if asksConsent && canSkipOptions}
            <div class="mt-2 text-zinc-950 dark:text-zinc-50">
                <LegalConsent />

                {#if !consent.accepted}
                    <P class="text-sm text-red-700 dark:text-red-400">
                        {consent.outdated ? m.summary_consent_updated() : m.summary_consent_required()}
                    </P>
                {/if}
            </div>
        {/if}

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

    <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 max-sm:flex-col max-sm:items-stretch">
        {#if shortener.rows.length > 0}
            <Button id={clearId} color="alternative" disabled={shortener.submitting} onclick={clear}>{m.addresses_clear()}</Button>
        {/if}

        <div class="empty:absolute" role="status">
            {#if shortener.removedRows.length > 0}
                <P class="flex items-center gap-2 text-sm text-zinc-600 max-sm:justify-between dark:text-zinc-400">
                    {isSingular( shortener.removedRows.length ) ? m.addresses_removed() : m.addresses_cleared()}
                    <Button
                        id={undoId}
                        class="min-h-11 sm:min-h-0"
                        size="xs"
                        color="alternative"
                        disabled={shortener.submitting}
                        onclick={undo}
                    >
                        {m.addresses_undo()}
                    </Button>
                </P>
            {/if}
        </div>

        {#if canSkipOptions}
            <Button class="gap-2" color="alternative" disabled={shortener.submitting} onclick={createNow}>
                {#if shortener.submitting}
                    <Spinner size="4" color="gray" />
                    {m.summary_creating( { done: shortener.progress, count: shortener.rows.length } )}
                {:else}
                    {m.addresses_create()}
                {/if}
            </Button>
        {/if}

        <Button
            class={`gap-2 max-sm:hidden ${ GLOW_BUTTON }`}
            color="primary"
            shadow
            disabled={shortener.submitting}
            onclick={next}
        >
            {m.addresses_continue()}
            <Icon name="forward" />
        </Button>
    </div>
</div>

<div
    class="sticky bottom-0 z-10 -mx-4 mt-2 border-t border-zinc-200 bg-white/95 px-4 py-3 sm:hidden dark:border-zinc-800 dark:bg-zinc-950/95"
    data-bottom-bar
>
    <Button
        class={`w-full gap-2 ${ GLOW_BUTTON }`}
        color="primary"
        shadow
        disabled={shortener.submitting}
        onclick={next}
    >
        {m.addresses_continue()}
        <Icon name="forward" />
    </Button>
</div>
