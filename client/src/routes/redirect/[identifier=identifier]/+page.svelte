<script lang="ts">
    /**
     * Redirection page of a short link, `/redirect/<uuid or slug>`. A new identifier in the address starts a new
     * visit, so the gate is keyed on it.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import RedirectGate from "#lib/components/redirect/RedirectGate.svelte";

    const identifier = $derived( page.params.identifier ?? "" );
</script>

<PageHead
    title={m.common_page_title( { title: m.redirect_page_title(), site: m.common_site_name() } )}
    description={m.redirect_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    {#key identifier}
        <RedirectGate {identifier} />
    {/key}
</main>
