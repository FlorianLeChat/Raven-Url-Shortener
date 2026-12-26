<script lang="ts">
    /**
     * Report page: names a short link and tells the administrator what is wrong with it, without opening it first. The
     * lead, which asks for the report, goes once it is sent, and the title says so. What happens to a report stands
     * beside the form on a wide screen and under it otherwise, until the form says it itself.
     *
     * @author Claude
     */
    import Li from "flowbite-svelte/Li.svelte";
    import * as m from "#lib/locales/messages.js";
    import List from "flowbite-svelte/List.svelte";
    import PageLead from "#lib/components/ui/PageLead.svelte";
    import SideNote from "#lib/components/ui/SideNote.svelte";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ReportForm from "#lib/components/redirect/ReportForm.svelte";

    const nextSteps = $derived( [ m.report_next_review(), m.report_next_close() ] );

    let isSent = $state( false );
</script>

<PageHead
    title={m.common_page_title( { title: m.report_page_title(), site: m.common_site_name() } )}
    description={m.report_page_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <PageTitle keyword={isSent ? m.report_sent_keyword() : m.report_page_keyword()} tone="iris" title={isSent ? m.report_sent_title() : m.report_page_title()} />

    {#if !isSent}
        <PageLead text={m.report_page_lead()} unavailableText={m.report_unavailable_text()} focusId="report-link" />
    {/if}

    <div class={[ "grid grid-cols-1 items-start gap-x-6 gap-y-2", !isSent && "lg:grid-cols-[minmax(0,1fr)_20rem]" ]}>
        <ReportForm bind:sent={isSent} />

        {#if !isSent}
            <SideNote title={m.report_sent_next()}>
                <List class="grid gap-2 ps-5" position="outside">
                    {#each nextSteps as step ( step )}
                        <Li>{step}</Li>
                    {/each}
                </List>
            </SideNote>
        {/if}
    </div>
</main>
