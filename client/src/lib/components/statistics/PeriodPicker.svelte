<script lang="ts">
    /**
     * Choice of the period the statistics cover, as a segmented control: one radio button a period, so the arrow keys
     * move between them and exactly one stays chosen. A period longer than the retention of the instance is left out,
     * since its first days hold no visit any more. Flowbite's `ButtonToggleGroup` lets the reader unselect the
     * chosen value and gives no arrow keys, so the control is hand-written, as the expiration presets are.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { access } from "#lib/state/access.svelte.js";
    import type { StatisticsDays } from "#lib/api/types.js";
    import { STATISTICS_PERIODS } from "#lib/config/statistics.js";

    let { days = $bindable() }: { days: StatisticsDays } = $props();

    const periods = $derived( STATISTICS_PERIODS.filter( ( period ) => period.days <= access.limits.statisticsDays ) );

    const name = $props.id();
</script>

<fieldset class="inline-flex gap-0.5 max-sm:flex rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800">
    <legend class="sr-only">{m.statistics_period_label()}</legend>

    {#each periods as period ( period.days )}
        <label class="relative max-sm:flex-1">
            <input class="peer sr-only" type="radio" {name} value={period.days} bind:group={days} />

            <span class="block cursor-pointer rounded-md px-3 py-2.5 text-center text-sm whitespace-nowrap max-sm:px-1 font-medium text-zinc-600 tabular-nums transition-colors duration-150 peer-checked:bg-white peer-checked:text-zinc-950 peer-checked:ring-1 peer-checked:ring-zinc-200 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500 hover:text-zinc-950 sm:py-1.5 dark:text-zinc-400 dark:peer-checked:bg-zinc-900 dark:peer-checked:text-zinc-50 dark:peer-checked:ring-zinc-700 dark:hover:text-zinc-50">
                {period.label()}
            </span>
        </label>
    {/each}
</fieldset>
