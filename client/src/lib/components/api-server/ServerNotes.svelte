<script lang="ts">
    /**
     * What the server of the reader needs before this site can use it, with the addresses to paste in its settings, and
     * what changes once connected. Each value carries the name of its setting, as the settings of the instance print
     * it. Once the server answers, only the value that may still be missing stays. The addresses depend on the host
     * serving the site, so they are read once mounted, in a box that keeps their place until then: the origin the browser announces, and the address of the website
     * with its path. On a wide screen what the server needs comes under the form and what changes beside it, in the grid
     * of the page.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import Li from "flowbite-svelte/Li.svelte";
    import * as m from "#lib/locales/messages.js";
    import List from "flowbite-svelte/List.svelte";
    import { ORIGIN_ID } from "./ServerForm.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { server } from "#lib/state/api-server.svelte.js";
    import { SETUP_GUIDE_URL } from "#lib/config/settings.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";

    const TRAILING_SLASH = /\/$/;

    let origin = $state( "" );
    let website = $state( "" );

    const isAnswering = $derived( server.chosen !== null && access.initialized !== null );

    const needs = $derived( [
        { text: m.server_needs_https(), id: undefined, name: null, address: "" },
        { text: m.server_needs_origin(), id: ORIGIN_ID, name: m.settings_private_api_origins(), address: origin },
        { text: m.server_needs_website(), id: undefined, name: m.settings_website_url(), address: website }
    ].slice( isAnswering ? 2 : 0 ) );

    const effects = $derived( [ m.server_effects_links(), m.server_effects_keys(), m.server_effects_browser() ] );

    onMount( () =>
    {
        origin = location.origin;
        website = new URL( resolve( "/" ), location.origin ).href.replace( TRAILING_SLASH, "" );
    } );
</script>

<div class="contents">
    <section class="max-w-reading">
        <Heading class="text-xl font-semibold text-zinc-950 dark:text-zinc-50" tag="h2">{m.server_needs_title()}</Heading>

        <List class="mt-3 grid grid-cols-[minmax(0,1fr)] gap-4 ps-5 text-zinc-700 dark:text-zinc-300" position="outside">
            {#each needs as need ( need.text )}
                <Li id={need.id} tabindex={need.id ? -1 : undefined}>
                    <P class="text-base text-inherit dark:text-inherit">{need.text}</P>

                    {#if need.name !== null}
                        <span class="mt-2 block text-sm font-medium text-zinc-950 dark:text-zinc-50">{need.name}</span>

                        <span class="mt-1.5 flex items-stretch gap-2">
                            <code class="flex min-w-0 flex-1 items-center rounded-md border border-zinc-200 bg-zinc-50 px-3 font-mono text-sm text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-50">
                                <span class="py-1.5 wrap-anywhere">{need.address || "\u00A0"}</span>
                            </code>

                            <CopyButton text={need.address} label={m.server_needs_copy( { name: need.name } )} iconOnly />
                        </span>
                    {/if}
                </Li>
            {/each}
        </List>

        <A
            class="mt-4 inline-flex min-h-11 items-center gap-1 font-medium text-primary-700 sm:min-h-6 dark:text-primary-400"
            href={SETUP_GUIDE_URL}
            target="_blank"
            rel="external noopener noreferrer"
        >
            {m.server_guide()}
            <NewTabMark />
        </A>
    </section>

    <section class="max-w-reading lg:col-start-2 lg:row-span-2 lg:row-start-1">
        <Heading class="text-xl font-semibold text-zinc-950 dark:text-zinc-50" tag="h2">{m.server_effects_title()}</Heading>

        <List class="mt-3 grid gap-4 ps-5 text-zinc-700 dark:text-zinc-300" position="outside">
            {#each effects as effect ( effect )}
                <Li>{effect}</Li>
            {/each}
        </List>
    </section>
</div>
