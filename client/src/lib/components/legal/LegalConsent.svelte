<script lang="ts">
    /**
     * Acceptance of the legal notice, the terms of use and the privacy policy, above the button creating the
     * links: a checkbox naming the three documents, then a link to each one. The stored choice is read once mounted,
     * so the prerendered page always starts unchecked. Unchecking it withdraws the consent.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import * as m from "#lib/locales/messages.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { LEGAL_DOCUMENTS } from "#lib/config/legal.js";
    import { consent } from "#lib/state/consent.svelte.js";

    onMount( () =>
    {
        consent.sync();
    } );
</script>

<div class="grid gap-1">
    <Checkbox
        class="mt-0.5 shrink-0"
        classes={{ div: "items-start font-normal text-zinc-950 dark:text-zinc-50" }}
        bind:checked={() => consent.accepted, ( accepted ) => consent.set( accepted )}
    >
        {m.consent_label()}
    </Checkbox>

    <ul class="flex flex-wrap gap-x-3 ps-6 text-xs" aria-label={m.consent_documents()}>
        {#each LEGAL_DOCUMENTS as document ( document.path )}
            <li>
                <A class="inline-flex min-h-6 items-center text-primary-700 dark:text-primary-400" href={document.path}>
                    {document.label()}
                </A>
            </li>
        {/each}
    </ul>
</div>
