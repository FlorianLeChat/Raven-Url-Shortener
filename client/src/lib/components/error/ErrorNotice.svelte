<script lang="ts">
    /**
     * Body of the error page. A missing page names the address that was asked for, in mono since a path is a machine
     * string, which is all the status code told the reader, so the code itself is not printed. Every word comes from
     * the catalogue: the message SvelteKit attaches to an error is English and written for a developer.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import * as m from "#lib/locales/messages.js";
    import RavenNotice from "#lib/components/ui/RavenNotice.svelte";

    const isMissing = $derived( page.status === 404 );
</script>

<RavenNotice
    keyword={isMissing ? m.error_keyword_not_found() : m.error_keyword_generic()}
    title={isMissing ? m.error_not_found_title() : m.error_generic_title()}
>
    {#if isMissing}
        {m.error_not_found_message()}
        <code class="font-mono text-base wrap-anywhere text-zinc-950 dark:text-zinc-50">{page.url.pathname}</code>.
    {:else}
        {m.error_generic_message()}
    {/if}
</RavenNotice>
