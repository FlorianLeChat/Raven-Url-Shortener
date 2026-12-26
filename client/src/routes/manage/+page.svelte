<script lang="ts">
    /**
     * Management page of a link, for its creator with its API key or for the administrator of the instance. The tab of
     * the browser names the open link, or the screen of the administrator.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ManagePage from "#lib/components/manage/ManagePage.svelte";

    const title = $derived.by( () =>
    {
        if ( manager.link !== null )
        {
            return m.manage_link_title( { slug: manager.link.slug } );
        }

        return manager.role === "admin" ? m.manage_admin_title() : m.manage_page_title();
    } );
</script>

<PageHead
    title={m.common_page_title( { title, site: m.common_site_name() } )}
    description={m.manage_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <ManagePage />
</main>
