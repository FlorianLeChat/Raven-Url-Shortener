<script lang="ts">
    /**
     * Report page: names a short link and tells the administrator what is wrong with it, without opening it first.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ReportForm from "#lib/components/redirect/ReportForm.svelte";
</script>

<PageHead
    title={m.common_page_title( { title: m.report_page_title(), site: m.common_site_name() } )}
    description={m.report_page_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <PageTitle keyword={m.report_page_keyword()} tone="iris" title={m.report_page_title()} />

    <P class="mt-2 max-w-reading text-zinc-600 dark:text-zinc-400">{m.report_lead()}</P>

    <ReportForm />
</main>
