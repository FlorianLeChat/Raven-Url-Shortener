<script lang="ts">
    /**
     * Statistics of the whole instance, for the administrators: the visits and the links created over the period, the
     * links that exist and the reviews waiting, then the visits a day and their breakdowns, the links created a day
     * and the links visited the most. Visits and creations are two charts rather than one with two axes, since their
     * scales have nothing in common. While reports or trust requests wait, a button under the figures opens their tab.
     *
     * @author Claude
     */
    import StatList from "./StatList.svelte";
    import TopLinks from "./TopLinks.svelte";
    import DailyChart from "./DailyChart.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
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
     * Opens the tab where the administrator reviews what waits.
     *
     * @author Claude
     */
    const openReviews = (): void =>
    {
        manager.adminTab = "reviews";
    };
</script>

<StatisticsFrame title={m.statistics_instance_title()} lead={m.statistics_instance_lead()} {read}>
    {#snippet children( statistics: InstanceStatistics )}
        <StatList items={figures( statistics )} />

        {#if statistics.pending.reports + statistics.pending.trustRequests > 0}
            <Button class="gap-2 justify-self-start" size="sm" color="alternative" onclick={openReviews}>
                <Icon name="flag" class="size-3.5" />
                {m.statistics_reviews_open()}
            </Button>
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
