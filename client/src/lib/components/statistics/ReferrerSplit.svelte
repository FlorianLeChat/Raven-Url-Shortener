<script lang="ts">
    /**
     * Where the visits come from: the share of direct visits against visits sent by another site, as one bar split in
     * two steps of the primary ink with a 2px gap between them, then the sites that sent the most. The legend prints
     * both counts beside a swatch, so the split never relies on colour alone. The API counts the sites beyond a hundred a
     * day together, under `other` in place of a host.
     *
     * Flowbite has no stacked bar, so the bar and its legend are hand-written.
     *
     * @author Claude
     */
    import BarList from "./BarList.svelte";
    import * as m from "#lib/locales/messages.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { roundShares } from "#lib/utils/statistics.js";
    import type { VisitStatistics } from "#lib/api/types.js";
    import { formatNumber, formatPercent } from "#lib/utils/format.js";

    let { referrers }: { referrers: VisitStatistics[ "referrers" ] } = $props();

    const titleId = $props.id();
    const total = $derived( referrers.direct + referrers.external );
    const directShare = $derived( total === 0 ? 0 : referrers.direct / total );

    const parts = $derived( [
        { label: m.statistics_direct(), value: referrers.direct, swatch: "bg-primary-800 dark:bg-primary-300", bar: "main" },
        { label: m.statistics_external(), value: referrers.external, swatch: "bg-primary-500 dark:bg-primary-500", bar: "other" }
    ] );

    const shares = $derived( roundShares( parts.map( ( part ) => part.value ), total ) );

    const hosts = $derived( referrers.hosts.map( ( { host, visits } ) => ( {
        label: host === "other" ? m.statistics_referrer_others() : host,
        value: visits,
        isMachine: host !== "other"
    } ) ) );
</script>

<section class="grid content-start gap-5" aria-labelledby={titleId}>
    <div class="grid gap-3">
        <Heading class="text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId}>{m.statistics_referrers()}</Heading>

        <div class="flex h-2.5 gap-0.5" aria-hidden="true">
            {#if referrers.direct > 0}
                <div class="h-full rounded-full {parts[ 0 ]?.swatch}" data-bar="main" style:width="{directShare * 100}%"></div>
            {/if}

            {#if referrers.external > 0}
                <div class="h-full grow rounded-full {parts[ 1 ]?.swatch}" data-bar="other"></div>
            {/if}

            {#if total === 0}
                <div class="h-full grow rounded-full bg-zinc-100 dark:bg-zinc-800"></div>
            {/if}
        </div>

        <ul class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
            {#each parts as part, index ( part.label )}
                <li class="flex items-center gap-2">
                    <span class="size-2.5 rounded-full {part.swatch}" data-bar={part.bar} aria-hidden="true"></span>
                    <span class="text-zinc-950 dark:text-zinc-100">{part.label}</span>

                    <span class="text-zinc-600 tabular-nums dark:text-zinc-400">
                        <span class="font-medium text-zinc-950 dark:text-zinc-50">{formatNumber( part.value )}</span>
                        · {formatPercent( shares[ index ] )}
                    </span>
                </li>
            {/each}
        </ul>
    </div>

    <BarList title={m.statistics_referrer_hosts()} items={hosts} total={referrers.external} />
</section>
