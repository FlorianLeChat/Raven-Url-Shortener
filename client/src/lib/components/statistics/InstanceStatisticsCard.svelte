<script lang="ts">
    /**
     * Statistics of the whole instance, for the administrators: the visits and the links created over the period, the
     * links that exist and the reviews waiting, then the visits a day and their breakdowns, the links created a day
     * and the links visited the most. Visits and creations are two charts rather than one with two axes, since their
     * scales have nothing in common. Reports and trust requests are reviewed from the console of the server, so while
     * some wait, the commands that list them show under the figures.
     *
     * @author Claude
     */
    import TopLinks from "./TopLinks.svelte";
    import P from "flowbite-svelte/P.svelte";
    import StatList from "./StatList.svelte";
    import DailyChart from "./DailyChart.svelte";
    import * as m from "#lib/locales/messages.js";
    import { formatNumber } from "#lib/utils/format.js";
    import { linkCount } from "#lib/utils/statistics.js";
    import StatisticsFrame from "./StatisticsFrame.svelte";
    import VisitBreakdowns from "./VisitBreakdowns.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import { getInstanceStatistics } from "#lib/api/manage.js";
    import type { StatisticsDays, InstanceStatistics } from "#lib/api/types.js";

    const read = $derived.by( () =>
    {
        const { key } = manager;

        return ( days: StatisticsDays ) => getInstanceStatistics( key, days );
    } );

    /**
     * Key figures of the instance: visits and links created over the period, links that exist and reviews waiting.
     *
     * @param statistics Statistics answered by the API.
     * @author Claude
     */
    const figures = ( statistics: InstanceStatistics ): { label: string; value: string; detail?: string }[] =>
    {
        const { links, pending } = statistics;
        const reviews = pending.reports + pending.trustRequests;

        return [
            { label: m.common_visits(), value: formatNumber( statistics.visits.total ) },
            { label: m.statistics_created(), value: formatNumber( links.created ) },
            {
                label: m.statistics_links_total(),
                value: formatNumber( links.total ),
                detail: m.statistics_links_detail( { disabled: formatNumber( links.disabled ), reported: formatNumber( links.reported ) } )
            },
            {
                label: m.statistics_reviews(),
                value: formatNumber( reviews ),
                detail: m.statistics_reviews_detail( {
                    reports: formatNumber( pending.reports ),
                    trustRequests: formatNumber( pending.trustRequests )
                } )
            }
        ];
    };

    /**
     * Console commands listing the reviews that wait, none for a kind without any.
     *
     * @param pending Reviews waiting, as the API counts them.
     * @author Claude
     */
    const reviewCommands = ( pending: InstanceStatistics[ "pending" ] ): string[] => [
        ...( pending.reports > 0 ? [ "php bin/console app:report list" ] : [] ),
        ...( pending.trustRequests > 0 ? [ "php bin/console app:trust-request list" ] : [] )
    ];
</script>

<StatisticsFrame title={m.statistics_instance_title()} lead={m.statistics_instance_lead()} {read}>
    {#snippet children( statistics: InstanceStatistics )}
        {@const commands = reviewCommands( statistics.pending )}

        <StatList items={figures( statistics )} />

        {#if commands.length > 0}
            <P class="flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                {m.statistics_reviews_help()}
                {#each commands as command ( command )}
                    <code class="font-mono wrap-anywhere text-zinc-950 dark:text-zinc-50">{command}</code>
                {/each}
            </P>
        {/if}

        <VisitBreakdowns visits={statistics.visits} />

        <div class="grid gap-8 lg:grid-cols-2">
            <DailyChart
                points={statistics.links.createdDaily.map( ( day ) => ( { date: day.date, value: day.links } ) )}
                label={m.statistics_created_daily()}
                valueLabel={m.common_links()}
                formatValue={linkCount}
            />

            <TopLinks links={statistics.topLinks} />
        </div>
    {/snippet}
</StatisticsFrame>
