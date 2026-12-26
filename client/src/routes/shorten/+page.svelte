<script lang="ts">
    /**
     * Shortener page: the three steps of the shortening flow. The tab of the browser is named after the step.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import { shortener, type Step } from "#lib/state/shortener.svelte.js";
    import ShortenerSteps from "#lib/components/shortener/ShortenerSteps.svelte";

    const titles: Record<Step, () => string> = {
        options: m.options_title,
        addresses: m.addresses_title,
        results: m.shorten_results_title
    };
</script>

<PageHead
    title={m.common_page_title( { title: titles[ shortener.step ](), site: m.common_site_name() } )}
    description={m.shorten_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <ShortenerSteps />
</main>
