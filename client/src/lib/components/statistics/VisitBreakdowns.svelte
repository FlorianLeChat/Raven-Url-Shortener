<script lang="ts">
    /**
     * Visits over a period, shared by the statistics of a link and of the instance: the visits a day, then the
     * browsers, the operating systems, the kinds of device and the origins, side by side once the width allows it.
     *
     * @author Claude
     */
    import BarList from "./BarList.svelte";
    import DailyChart from "./DailyChart.svelte";
    import * as m from "#lib/locales/messages.js";
    import ReferrerSplit from "./ReferrerSplit.svelte";
    import { visitCount } from "#lib/utils/statistics.js";
    import type { VisitStatistics, StatisticsCount } from "#lib/api/types.js";
    import { deviceName, systemName, browserName } from "#lib/config/statistics.js";

    let { visits }: { visits: VisitStatistics } = $props();

    /**
     * Names the values of a breakdown for the reader.
     *
     * @param counts Breakdown as the API sends it.
     * @param name Translation of a value of the breakdown.
     * @author Claude
     */
    const named = ( counts: StatisticsCount[], name: ( code: string ) => string ): { label: string; value: number }[] =>
        counts.map( ( count ) => ( { label: name( count.name ), value: count.visits } ) );

    const points = $derived( visits.daily.map( ( day ) => ( { date: day.date, value: day.visits } ) ) );
</script>

<div class="grid gap-8">
    <DailyChart {points} label={m.statistics_visits_daily()} valueLabel={m.statistics_visits()} formatValue={visitCount} />

    <div class="grid gap-8 md:grid-cols-2 xl:grid-cols-4">
        <BarList title={m.statistics_browsers()} items={named( visits.browsers, browserName )} total={visits.total} />

        <BarList title={m.statistics_systems()} items={named( visits.operatingSystems, systemName )} total={visits.total} />

        <BarList title={m.statistics_devices()} items={named( visits.devices, deviceName )} total={visits.total} />

        <ReferrerSplit referrers={visits.referrers} />
    </div>
</div>
