<script lang="ts">
    /**
     * Links of the instance visited the most over the period, each with its count over a thin bar scaled to the first
     * one, and a button that opens it for its management. A link the API refuses to open, such as one waiting for the
     * review of a report, says why on its own row. Its heading is as tall as the caption of a chart, with its button,
     * so the two line up when they sit side by side.
     *
     * Flowbite has no bar chart, so the bars are hand-written.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { openAsAdmin } from "#lib/utils/manage.js";
    import { formatNumber } from "#lib/utils/format.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { InstanceStatistics } from "#lib/api/types.js";

    let { links }: { links: InstanceStatistics[ "topLinks" ] } = $props();

    const titleId = $props.id();
    const max = $derived( Math.max( 1, ...links.map( ( link ) => link.visits ) ) );

    let opening = $state<string | null>( null );
    let errors = $state<Record<string, string>>( {} );

    /**
     * Opens a link for its management, or tells on its row why the API refused it.
     *
     * @param id UUID of the link.
     * @author Claude
     */
    const open = async ( id: string ): Promise<void> =>
    {
        opening = id;

        const result = await openAsAdmin( id );

        opening = null;

        if ( !result.ok )
        {
            errors = { ...errors, [ id ]: result.error === "network" ? m.common_error_network() : result.error.message };
        }
    };
</script>

<section class="grid content-start gap-3" aria-labelledby={titleId}>
    <Heading class="flex min-h-8.5 items-center text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId}>
        {m.statistics_top_links()}
    </Heading>

    {#if links.length === 0}
        <P class="text-sm text-zinc-600 dark:text-zinc-400">{m.statistics_none()}</P>
    {:else}
        <ol class="grid grid-cols-[minmax(0,1fr)] gap-3">
            {#each links as link ( link.id )}
                <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1">
                    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-1">
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="min-w-0 truncate max-sm:wrap-anywhere max-sm:whitespace-normal font-mono text-zinc-950 dark:text-zinc-100" title={link.slug}>{link.slug}</span>
                            <span class="shrink-0 font-medium text-zinc-950 tabular-nums dark:text-zinc-50">{formatNumber( link.visits )}</span>
                        </div>

                        <div class="h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                            <div class="h-full rounded-full bg-primary-500 dark:bg-primary-400" data-bar style:width="{link.visits / max * 100}%"></div>
                        </div>
                    </div>

                    <Button
                        class="min-h-11 gap-1.5 sm:min-h-0"
                        size="xs"
                        color="alternative"
                        disabled={opening !== null}
                        aria-label={m.manage_search_open_label( { slug: link.slug } )}
                        onclick={() => open( link.id )}
                    >
                        {#if opening === link.id}
                            <Spinner size="4" color="gray" />
                        {/if}

                        {m.manage_search_open()}
                    </Button>

                    {#if errors[ link.id ]}
                        <P class="col-span-2 flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                            <Icon name="error" class="mt-0.5 size-3.5" />
                            {errors[ link.id ]}
                        </P>
                    {/if}
                </li>
            {/each}
        </ol>
    {/if}
</section>
