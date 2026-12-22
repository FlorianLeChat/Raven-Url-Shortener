<script lang="ts">
    /**
     * Redirection page of a short link, `/redirect/<uuid or slug>`. A new identifier in the address starts a new
     * visit, so the gate is keyed on it. The gate names the tab too, after the screen it shows.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import RedirectGate from "#lib/components/redirect/RedirectGate.svelte";

    const identifier = $derived( page.params.identifier ?? "" );
</script>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    {#key identifier}
        <RedirectGate {identifier} />
    {/key}
</main>
