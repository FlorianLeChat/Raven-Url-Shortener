<script lang="ts">
    /**
     * Frame of a legal page: its title, opened by a keyword in the legal tone, its lead and date of the version in
     * force, the list of the three legal documents beside the text from 1024px (the footer alone lists them on narrower
     * screens, where the list would push the text down), and the text itself, held to a reading measure. The list of
     * documents is hand-written: Flowbite `Listgroup` marks its current item with `aria-current="true"` rather than
     * `"page"` and fills it with the primary colour, and its links are not text links, which the Flowbite `A` would
     * style and underline. The list is named for view transitions: between two legal pages it stays in place while the
     * text changes beside it, and only the highlight of the current document crossfades. The facts about who runs the
     * site are read once the page is mounted, since the prerendered page cannot know them (see LegalFact). A reader
     * who left a task to read the document finds a link back to it above the title.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import { onMount, type Snippet } from "svelte";
    import { formatDay } from "#lib/utils/format.js";
    import LegalUnavailable from "./LegalUnavailable.svelte";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import { siteLegal } from "#lib/state/site-legal.svelte.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import WayBackLink from "#lib/components/ui/WayBackLink.svelte";
    import { LEGAL_DOCUMENTS, LEGAL_VERSION } from "#lib/config/legal.js";

    let {
        keyword,
        title,
        lead,
        children
    }: { keyword: string; title: string; lead: string; children: Snippet } = $props();

    const navLink = [
        "block rounded-md px-2.5 py-1.5 text-sm text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950",
        "dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-50",
        "aria-[current=page]:bg-zinc-100 aria-[current=page]:font-medium aria-[current=page]:text-zinc-950",
        "dark:aria-[current=page]:bg-zinc-800 dark:aria-[current=page]:text-zinc-50"
    ];

    onMount( () =>
    {
        void siteLegal.load();
    } );
</script>

<PageHead title={m.common_page_title( { title, site: m.common_site_name() } )} description={lead} />

<main
    class="mx-auto mt-10 mb-16 grid w-[min(65rem,100%-2rem)] grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-16"
    id="content"
>
    <nav class="[view-transition-name:legal-navigation] max-lg:hidden lg:sticky lg:top-20 lg:self-start" aria-label={m.legal_navigation()}>
        <ul class="grid gap-1">
            {#each LEGAL_DOCUMENTS as document ( document.path )}
                <li>
                    <a class={navLink} href={document.path} aria-current={page.url.pathname === document.path ? "page" : undefined}>
                        {document.label()}
                    </a>
                </li>
            {/each}
        </ul>
    </nav>

    <article class="max-w-reading">
        <WayBackLink />

        <PageTitle {keyword} tone="iris" {title} />

        <P class="mt-1.5 text-zinc-600 dark:text-zinc-400">{lead}</P>

        <P class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{m.legal_updated( { date: formatDay( LEGAL_VERSION ) } )}</P>

        <LegalUnavailable />

        <div class="mt-8 grid gap-8">
            {@render children()}
        </div>
    </article>
</main>
