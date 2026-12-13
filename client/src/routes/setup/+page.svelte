<script lang="ts">
    /**
     * Setup page of a new instance: its token, its features and its first administrator API key.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import SetupPage from "#lib/components/setup/SetupPage.svelte";
</script>

<PageHead
    title={m.common_page_title( { title: m.setup_page_title(), site: m.common_site_name() } )}
    description={m.setup_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <SetupPage />
</main>
