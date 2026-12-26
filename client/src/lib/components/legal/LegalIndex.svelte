<script lang="ts">
    /**
     * Index opening a long legal page: a link to each of its sections, in two columns from 640px. On a phone the
     * list is folded behind a button, so the text starts on the first screen.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";

    let { sections }: { sections: { id: string; title: () => string }[] } = $props();

    const listId = $props.id();

    let isOpen = $state( false );
</script>

<nav aria-label={m.legal_index()}>
    <P class="text-sm font-medium text-zinc-950 max-sm:hidden dark:text-zinc-50">{m.legal_index()}</P>

    <Button
        class="w-full justify-between sm:hidden"
        color="alternative"
        aria-expanded={isOpen}
        aria-controls={listId}
        onclick={() => ( isOpen = !isOpen )}
    >
        {m.legal_index()}
        <Icon name={isOpen ? "chevronUp" : "chevronDown"} />
    </Button>

    <ul id={listId} class={[ "mt-1 gap-x-6 sm:columns-2", !isOpen && "max-sm:hidden" ]}>
        {#each sections as section ( section.id )}
            <li class="break-inside-avoid">
                <A class="block py-3 text-sm text-primary-700 sm:py-1 dark:text-primary-400" href={`#${ section.id }`} onclick={() => ( isOpen = false )}>{section.title()}</A>
            </li>
        {/each}
    </ul>
</nav>
