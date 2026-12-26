<script lang="ts">
    /**
     * Server page: connects the site to the Raven API the reader hosts.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ServerForm from "#lib/components/api-server/ServerForm.svelte";
    import ServerNotes from "#lib/components/api-server/ServerNotes.svelte";
</script>

<PageHead
    title={m.common_page_title( { title: m.server_title(), site: m.common_site_name() } )}
    description={m.server_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <PageTitle keyword={m.server_keyword()} tone="iris" title={m.server_title()} />

    <P class="mt-2 max-w-reading text-zinc-600 dark:text-zinc-400">{m.server_lead()}</P>

    <div class="mt-6 grid grid-cols-1 items-start gap-10 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-x-6">
        <ServerForm />

        <ServerNotes />
    </div>
</main>
