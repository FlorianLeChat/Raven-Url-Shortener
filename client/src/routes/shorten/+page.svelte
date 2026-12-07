<script lang="ts">
    /**
     * Shortener page: the three steps of the shortening flow. Each step is a component; this page only picks
     * the current one, and gives each step a short rise as it comes in.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import OptionsStep from "#lib/components/options/OptionsStep.svelte";
    import ResultsStep from "#lib/components/results/ResultsStep.svelte";
    import AddressStep from "#lib/components/shortener/AddressStep.svelte";
</script>

<PageHead
    title={m.common_page_title( { title: m.addresses_title(), site: m.common_site_name() } )}
    description={m.shorten_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    {#key shortener.step}
        <div class="motion-safe:animate-rise">
            {#if shortener.step === "addresses"}
                <AddressStep />
            {:else if shortener.step === "options"}
                <OptionsStep />
            {:else}
                <ResultsStep />
            {/if}
        </div>
    {/key}
</main>
