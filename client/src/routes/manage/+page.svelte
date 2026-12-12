<script lang="ts">
    /**
     * Management page of a link, for its creator with its API key or for the administrator of the instance.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ManagePage from "#lib/components/manage/ManagePage.svelte";
</script>

<PageHead
    title={m.common_page_title( { title: m.manage_page_title(), site: m.common_site_name() } )}
    description={m.manage_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <ManagePage />
</main>
