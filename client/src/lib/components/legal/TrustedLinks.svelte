<script lang="ts">
    /**
     * Short links the visitor chose to open without the warning page, with a way back on each: the choice made on that
     * page would otherwise be final, since a trusted link never shows it again. "Every link" is a choice of its own,
     * beside the links trusted one by one. The list is read from the browser once mounted, so the prerendered page
     * shows none. A link trusted before its slug was kept shows its UUID. After a change, the focus goes to the text
     * above the list, since the button pressed is gone.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Button from "flowbite-svelte/Button.svelte";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { readTrust, forgetTrust, forgetTrustInAll } from "#lib/utils/trust.js";

    let trust = $state<ReturnType<typeof readTrust>>( { all: false, links: [] } );

    const leadId = $props.id();
    const links = $derived( trust.links.toReversed() );
    const isEmpty = $derived( !trust.all && links.length === 0 );

    /**
     * Forgets a choice, then shows what is left.
     *
     * @param forget Forgets the choice in the storage of the browser.
     * @author Claude
     */
    const change = ( forget: () => void ): void =>
    {
        forget();
        trust = readTrust();
        void focusAfterUpdate( leadId );
    };

    onMount( () =>
    {
        trust = readTrust();
    } );
</script>

{#snippet row( name: string, isMachine: boolean, label: string, forget: () => void )}
    <li class="flex items-center justify-between gap-3 py-2.5">
        <span class={[ "min-w-0 text-sm wrap-anywhere text-zinc-950 dark:text-zinc-50", isMachine && "font-mono" ]}>{name}</span>

        <Button class="min-h-11 shrink-0 sm:min-h-0" size="xs" color="alternative" aria-label={label} onclick={() => change( forget )}>
            {m.privacy_trusted_forget()}
        </Button>
    </li>
{/snippet}

<P class="leading-7" id={leadId} tabindex={-1} role="status">
    {isEmpty ? m.privacy_trusted_empty() : m.privacy_trusted_text()}
</P>

{#if !isEmpty}
    <ul class="divide-y divide-zinc-200 border-y border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800">
        {#if trust.all}
            {@render row( m.privacy_trusted_all(), false, m.privacy_trusted_all_forget(), forgetTrustInAll )}
        {/if}

        {#each links as link ( link.id )}
            {@render row( link.slug ?? link.id, true, m.privacy_trusted_forget_label( { slug: link.slug ?? link.id } ), () => forgetTrust( link.id ) )}
        {/each}
    </ul>
{/if}
