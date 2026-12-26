<script lang="ts">
    /**
     * Index opening a long legal page: a link to each of its sections, in two columns from 640px.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";

    let { sections }: { sections: { id: string; title: () => string }[] } = $props();
</script>

<nav aria-label={m.legal_index()}>
    <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50">{m.legal_index()}</P>

    <ul class="mt-1 gap-x-6 sm:columns-2">
        {#each sections as section ( section.id )}
            <li class="break-inside-avoid">
                <A class="block py-3 text-sm text-primary-700 sm:py-1 dark:text-primary-400" href={`#${ section.id }`}>{section.title()}</A>
            </li>
        {/each}
    </ul>
</nav>
