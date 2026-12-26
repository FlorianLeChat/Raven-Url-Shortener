<script lang="ts">
    /**
     * Help page: the questions of the visitors and of the link creators, each with its answer.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import HelpAnswers from "#lib/components/help/HelpAnswers.svelte";
</script>

<PageHead title={m.common_page_title( { title: m.help_title(), site: m.common_site_name() } )} description={m.help_lead()} />

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <HelpAnswers />
</main>
