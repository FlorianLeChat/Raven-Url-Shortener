<script lang="ts">
    /**
     * Breakdown of a count as a ranked list: each value with its count and its share, over a thin bar scaled to the
     * largest one. The numbers are printed, so the bars only help the eye compare and are hidden from screen readers.
     * Every bar wears the same primary ink: the label, not the colour, says what a row is.
     *
     * Flowbite has no bar chart, so the bars are hand-written.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { formatNumber, formatPercent } from "#lib/utils/format.js";

    let { title, items, total }: { title: string; items: { label: string; value: number }[]; total: number } = $props();

    const titleId = $props.id();
    const max = $derived( Math.max( 1, ...items.map( ( item ) => item.value ) ) );
</script>

<section class="grid content-start gap-3" aria-labelledby={titleId}>
    <Heading class="text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId}>{title}</Heading>

    {#if items.length === 0}
        <P class="text-sm text-zinc-600 dark:text-zinc-400">{m.statistics_none()}</P>
    {:else}
        <ol class="grid grid-cols-[minmax(0,1fr)] gap-2.5">
            {#each items as item ( item.label )}
                <li class="grid grid-cols-[minmax(0,1fr)] gap-1">
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="min-w-0 truncate text-zinc-950 dark:text-zinc-100" title={item.label}>{item.label}</span>

                        <span class="shrink-0 text-zinc-600 tabular-nums dark:text-zinc-400">
                            <span class="font-medium text-zinc-950 dark:text-zinc-50">{formatNumber( item.value )}</span>
                            · {formatPercent( total === 0 ? 0 : item.value / total )}
                        </span>
                    </div>

                    <div class="h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                        <div class="h-full rounded-full bg-primary-500 dark:bg-primary-400" style:width="{item.value / max * 100}%"></div>
                    </div>
                </li>
            {/each}
        </ol>
    {/if}
</section>
