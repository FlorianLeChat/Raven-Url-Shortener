<script lang="ts">
    /**
     * Statistics of a managed link, for its creator and the administrators: the visits of the period, today's, the
     * average a day and the busiest day, then the visits a day and their breakdowns. Days are UTC days, as the API
     * counts them. The statistics are read again when the UUID or the key changes, not on every change of the link.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import StatList from "./StatList.svelte";
    import * as m from "#lib/locales/messages.js";
    import StatisticsFrame from "./StatisticsFrame.svelte";
    import VisitBreakdowns from "./VisitBreakdowns.svelte";
    import { getLinkStatistics } from "#lib/api/manage.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { formatDay, formatNumber } from "#lib/utils/format.js";
    import type { ManagedLink, StatisticsDays, LinkStatistics } from "#lib/api/types.js";

    let { link }: { link: ManagedLink } = $props();

    const id = $derived( link.id );

    const read = $derived.by( () =>
    {
        const linkId = id;
        const { key } = manager;

        return ( days: StatisticsDays ) => getLinkStatistics( linkId, key, days );
    } );

    /**
     * Key figures of the period: its visits, today's, the average a day and the busiest day.
     *
     * @param statistics Statistics answered by the API.
     * @author Claude
     */
    const figures = ( statistics: LinkStatistics ): { label: string; value: string; detail?: string }[] =>
    {
        const today = statistics.daily.at( -1 )?.visits ?? 0;
        const peak = statistics.daily.reduce( ( best, day ) => ( day.visits > best.visits ? day : best ), { date: "", visits: 0 } );
        const average = Math.round( statistics.total / statistics.period.days * 10 ) / 10;

        return [
            { label: m.statistics_visits(), value: formatNumber( statistics.total ) },
            { label: m.statistics_today(), value: formatNumber( today ) },
            { label: m.statistics_average(), value: formatNumber( average ) },
            { label: m.statistics_peak(), value: formatNumber( peak.visits ), detail: peak.date === "" ? undefined : formatDay( peak.date ) }
        ];
    };
</script>

<StatisticsFrame title={m.statistics_link_title()} lead={m.statistics_link_lead()} {read}>
    {#snippet children( statistics: LinkStatistics )}
        <StatList items={figures( statistics )} />

        {#if statistics.total === 0}
            <P class="text-sm text-zinc-600 dark:text-zinc-400">{m.statistics_empty()}</P>
        {:else}
            <VisitBreakdowns visits={statistics} />
        {/if}
    {/snippet}
</StatisticsFrame>
