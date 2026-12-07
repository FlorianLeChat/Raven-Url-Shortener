<script lang="ts">
    /**
     * Error page, mostly met on a mistyped or expired address. The static build serves it as `404.html` for every
     * path it does not know.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ErrorNotice from "#lib/components/error/ErrorNotice.svelte";

    const title = $derived( page.status === 404 ? m.error_not_found_title() : m.error_generic_title() );
</script>

<PageHead
    title={m.common_page_title( { title, site: m.common_site_name() } )}
    description={m.error_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)] sm:mt-16" id="content">
    <ErrorNotice />
</main>
