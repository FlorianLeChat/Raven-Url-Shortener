<script lang="ts">
    /**
     * First step: the addresses to shorten. An address is added with the field at the top, and a paste of
     * several lines adds one row per line. The short link prefix depends on the host serving the site, so
     * it is read once mounted.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import Kbd from "flowbite-svelte/Kbd.svelte";
    import AddressRow from "./AddressRow.svelte";
    import StepHeader from "./StepHeader.svelte";
    import * as m from "#lib/locales/messages.js";
    import ClosedNotice from "./ClosedNotice.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import { isSingular } from "#lib/utils/format.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { shortUrlPrefix } from "#lib/utils/links.js";
    import { MAX_ADDRESSES } from "#lib/config/shortener.js";
    import { continueToOptions } from "#lib/utils/history.js";
    import { shortener } from "#lib/state/shortener.svelte.js";

    let draft = $state( "" );
    let prefix = $state( "/redirect/" );
    let skipped = $state( 0 );

    const isFull = $derived( shortener.remaining === 0 );
    const hasTypedAddress = $derived( shortener.rows.some( ( row ) => row.url.trim() !== "" ) );
    const showProblemCount = $derived( shortener.invalidRows.length > 0 && ( shortener.attempted || hasTypedAddress ) );
    const countLabel = $derived(
        isSingular( shortener.rows.length )
            ? m.addresses_count_one( { count: shortener.rows.length, max: MAX_ADDRESSES } )
            : m.addresses_count_other( { count: shortener.rows.length, max: MAX_ADDRESSES } )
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
        draft = "";
    };

    const onkeydown = ( event: KeyboardEvent ) =>
    {
        if ( event.key === "Enter" )
        {
            event.preventDefault();
            addDraft( draft );
        }
    };

    const onpaste = ( event: ClipboardEvent ) =>
    {
        const text = event.clipboardData?.getData( "text" ) ?? "";

        if ( text.includes( "\n" ) )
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
    <div class="flex gap-2 border-b border-zinc-200 p-4 dark:border-zinc-800">
        <Input
            class="font-sans"
            type="url"
            bind:value={draft}
            disabled={isFull}
            {onkeydown}
            {onpaste}
            placeholder={m.addresses_paste_placeholder()}
            aria-label={m.addresses_paste_label()}
        />

        <Button class="shrink-0 gap-2" color="alternative" disabled={isFull} onclick={() => addDraft( draft )}>
            {m.addresses_add()}
            <Kbd class="hidden px-1.5 py-0.5 text-xs sm:inline" aria-hidden="true">{m.addresses_add_key()}</Kbd>
        </Button>
    </div>

    {#if shortener.rows.length > 0}
        <div
            class="hidden border-b border-zinc-200 px-4 py-2.5 text-sm font-medium text-zinc-600 lg:grid lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)_2.25rem] lg:gap-3 dark:border-zinc-800 dark:text-zinc-400"
            aria-hidden="true"
        >
            <span>{m.addresses_column_url()}</span>

            <span>{m.common_slug()}</span>
        </div>

        <ul>
            {#each shortener.rows as row, index ( row.id )}
                <AddressRow
                    bind:row={shortener.rows[ index ]}
                    position={index + 1}
                    {prefix}
                    revealed={shortener.attempted}
                    onremove={() => shortener.removeRow( row.id )}
                />
            {/each}
        </ul>
    {:else}
        <P class="px-4 py-10 text-center text-zinc-600 dark:text-zinc-400">{m.addresses_empty()}</P>
    {/if}

    <div class="flex flex-wrap items-center gap-2 px-4 py-3 text-sm text-zinc-600 dark:text-zinc-400">
        <Button class="gap-2" size="sm" color="alternative" disabled={isFull} onclick={() => shortener.addEmptyRow()}>
            <Icon name="add" />
            {m.addresses_add_row()}
        </Button>

        <span class="ms-auto flex flex-wrap justify-end gap-x-3">
            <span>{countLabel}</span>

            {#if showProblemCount}
                <span class="text-red-700 dark:text-red-400">{problemLabel}</span>
            {/if}
        </span>
    </div>
</section>

<div class="mt-3.5 flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
    <div class="grid gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
        <span class="flex items-start gap-1.5"><Icon name="lines" class="mt-0.75 size-3.5 shrink-0" />{m.addresses_hint_lines()}</span>

        <span class="flex items-start gap-1.5"><Icon name="text" class="mt-0.75 size-3.5 shrink-0" />{m.addresses_hint_slug()}</span>

        {#if skipped > 0}
            <span class="text-red-700 dark:text-red-400" role="status">
                {isSingular( skipped )
                    ? m.addresses_skipped_one( { count: skipped, max: MAX_ADDRESSES } )
                    : m.addresses_skipped_other( { count: skipped, max: MAX_ADDRESSES } )}
            </span>
        {/if}
    </div>

    <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 max-sm:flex-col max-sm:items-stretch">
        {#if shortener.rows.length > 0}
            <Button color="alternative" onclick={() => shortener.clearRows()}>{m.addresses_clear()}</Button>
        {:else if shortener.clearedRows.length > 0}
            <P class="flex items-center gap-2 text-sm text-zinc-600 max-sm:justify-between dark:text-zinc-400" role="status">
                {m.addresses_cleared()}
                <Button size="xs" color="alternative" onclick={() => shortener.restoreRows()}>{m.addresses_undo()}</Button>
            </P>
        {/if}

        <Button
            class={`gap-2 ${ GLOW_BUTTON }`}
            color="primary"
            shadow
            disabled={shortener.rows.length === 0}
            onclick={continueToOptions}
        >
            {m.addresses_continue()}
            <Icon name="forward" />
        </Button>
    </div>
</div>
