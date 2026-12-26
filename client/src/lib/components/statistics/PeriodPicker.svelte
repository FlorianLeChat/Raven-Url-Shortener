<script lang="ts">
    /**
     * Choice of the period the statistics cover. A period longer than the retention of the instance is left out, since
     * its first days hold no visit any more.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { access } from "#lib/state/access.svelte.js";
    import type { StatisticsDays } from "#lib/api/types.js";
    import { STATISTICS_PERIODS } from "#lib/config/statistics.js";
    import SegmentedChoice from "#lib/components/ui/SegmentedChoice.svelte";

    let { days = $bindable() }: { days: StatisticsDays } = $props();

    const options = $derived( STATISTICS_PERIODS
        .filter( ( period ) => period.days <= access.limits.statisticsDays )
        .map( ( period ) => ( { value: period.days, label: period.label } ) ) );
</script>

<SegmentedChoice legend={m.statistics_period_label()} {options} value={days} onpick={( picked ) => ( days = picked )} />
