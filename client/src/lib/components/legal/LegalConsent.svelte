<script lang="ts">
    /**
     * Acceptance of the legal notice, the terms of use and the privacy policy, above the button creating the
     * links: a checkbox, then a link to each document, which describe it. The stored choice is read once mounted,
     * so the prerendered page always starts unchecked. Unchecking it withdraws the consent. A reader who accepted an
     * earlier version is told, inside the label of the checkbox, on which day the documents changed and that the new
     * version needs their consent, so the empty box never reads as the site forgetting them.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import * as m from "#lib/locales/messages.js";
    import { formatDay } from "#lib/utils/format.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { consent } from "#lib/state/consent.svelte.js";
    import { CONSENT_ID, LEGAL_VERSION, LEGAL_DOCUMENTS } from "#lib/config/legal.js";

    const documentsId = $props.id();

    onMount( () =>
    {
        consent.sync();
    } );
</script>

<div class="grid gap-1 max-sm:gap-0">
    <Checkbox
        id={CONSENT_ID}
        class="mt-0.5 shrink-0"
        classes={{ div: "min-h-6 items-start max-sm:min-h-11 max-sm:py-2.5 font-normal text-zinc-950 dark:text-zinc-50" }}
        aria-describedby={documentsId}
        bind:checked={() => consent.accepted, ( accepted ) => consent.set( accepted )}
    >
        {#if consent.outdated}
            <span>
                <strong class="block font-semibold text-amber-800 dark:text-amber-300">
                    {m.consent_updated( { date: formatDay( LEGAL_VERSION ) } )}
                </strong>
                {m.consent_label_updated()}
            </span>
        {:else}
            {m.consent_label()}
        {/if}
    </Checkbox>

    <ul id={documentsId} class="flex flex-wrap gap-x-3 ps-6 text-xs max-sm:gap-x-0 max-sm:ps-4">
        {#each LEGAL_DOCUMENTS as document ( document.path )}
            <li>
                <A class="inline-flex min-h-11 items-center text-primary-700 max-sm:px-2 sm:min-h-6 dark:text-primary-400" href={document.path}>
                    {document.shortLabel()}
                </A>
            </li>
        {/each}
    </ul>
</div>
