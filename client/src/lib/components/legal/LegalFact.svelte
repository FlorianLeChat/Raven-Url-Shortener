<script lang="ts">
    /**
     * One fact the administrator gives about who runs the site (see SiteLegal), the contact address as a mail link and
     * the country by its name. A muted line replaces it while it is read, when the server does not answer, which the
     * notice of the page explains (see LegalUnavailable), and when the administrator left it empty.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import * as m from "#lib/locales/messages.js";
    import { formatCountry } from "#lib/utils/format.js";
    import type { LegalSettings } from "#lib/api/types.js";
    import { siteLegal } from "#lib/state/site-legal.svelte.js";

    let { name }: { name: keyof LegalSettings } = $props();

    const value = $derived( siteLegal.facts?.[ name ] ?? "" );

    const placeholder = $derived.by( () =>
    {
        if ( siteLegal.facts !== null )
        {
            return m.legal_fact_missing();
        }

        return siteLegal.unavailable ? m.legal_fact_unavailable() : m.legal_fact_loading();
    } );
</script>

{#if value === ""}
    <span class="font-normal text-zinc-600 dark:text-zinc-400">{placeholder}</span>
{:else if name === "contact"}
    <A class="inline-flex items-center py-0.5 font-medium max-sm:min-h-11 wrap-anywhere text-primary-700 dark:text-primary-400" href={`mailto:${ value }`}>{value}</A>
{:else}
    <span class="wrap-anywhere">{name === "country" ? formatCountry( value ) : value}</span>
{/if}
