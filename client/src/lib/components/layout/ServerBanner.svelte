<script lang="ts">
    /**
     * Strip under the header naming the server the reader connected the site to, on every page but the ones that say it
     * themselves: the server page, and the redirection page, whose link has a server of its own. A reader who forgot
     * their choice then knows why their links are missing, and one whose server is down reads it here, with a way to
     * ask again, before filling a form nothing would answer. It scrolls away with the page, and shows once mounted,
     * since the prerendered page cannot know the choice.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { server } from "#lib/state/api-server.svelte.js";

    const SILENT_ROUTES: ( string | null )[] = [ "/server", "/redirect/[identifier=identifier]" ];

    const isShown = $derived( server.chosen !== null && !SILENT_ROUTES.includes( page.route.id ) );

    onMount( () =>
    {
        server.sync();
    } );
</script>

{#if isShown}
    <aside class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900" aria-label={m.server_banner_label()}>
        <div class="mx-auto flex w-[min(65rem,100%-2rem)] items-center justify-between gap-4 text-sm">
            <div class="min-w-0" role="status">
                {#if access.unavailable}
                    <P class="flex items-start gap-2 py-2 text-sm font-medium wrap-anywhere text-red-700 dark:text-red-400">
                        <Icon name="error" class="mt-0.5 size-4" />
                        {m.server_unavailable( { server: server.name } )}
                    </P>
                {:else}
                    <P class="flex items-start gap-2 py-2 text-sm text-zinc-600 dark:text-zinc-400">
                        <Icon name="server" class="mt-0.5 size-4" />
                        <span class="min-w-0">
                            {m.server_banner()}
                            <span class="font-mono wrap-anywhere text-zinc-950 dark:text-zinc-50">{server.name}</span>
                        </span>
                    </P>
                {/if}
            </div>

            <div class="flex shrink-0 items-center gap-3">
                {#if access.unavailable}
                    <Button class="my-1 min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={() => void access.load()}>
                        {m.common_retry()}
                    </Button>
                {/if}

                <A class="inline-flex min-h-11 shrink-0 items-center font-medium text-primary-700 sm:min-h-9 dark:text-primary-400" href={resolve( "/server" )}>
                    {m.server_banner_change()}
                </A>
            </div>
        </div>
    </aside>
{/if}
