<script lang="ts">
    /**
     * Shortener page: the three steps of the shortening flow.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ShortenerSteps from "#lib/components/shortener/ShortenerSteps.svelte";
</script>

<PageHead
    title={m.common_page_title( { title: m.addresses_title(), site: m.common_site_name() } )}
    description={m.shorten_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <ShortenerSteps />
</main>
