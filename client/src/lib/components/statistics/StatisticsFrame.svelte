<script lang="ts" generics="T">
    /**
     * Card of statistics read from the API: a title, a lead and the choice of the period, then what the API answered.
     * It asks again whenever the period or the request changes, and ignores an answer that arrives after a newer
     * request. While a new period loads, the figures of the previous one stay, dimmed and marked busy, rather than
     * jumping back to a spinner. After a failure a button asks again, since the period picker alone would not.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import { untrack, type Snippet } from "svelte";
    import PeriodPicker from "./PeriodPicker.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import type { ManageResult } from "#lib/api/manage.js";
    import type { StatisticsDays } from "#lib/api/types.js";
    import { DEFAULT_STATISTICS_DAYS } from "#lib/config/statistics.js";

    let {
        title,
        lead,
        read,
        children
    }: {
        title: string;
        lead: string;
        read: ( days: StatisticsDays ) => Promise<ManageResult<T>>;
        children: Snippet<[ T ]>;
    } = $props();

    const titleId = $props.id();

    let days = $state<StatisticsDays>( access.limits.statisticsDays < DEFAULT_STATISTICS_DAYS ? 7 : DEFAULT_STATISTICS_DAYS );
    let data = $state<T | null>( null );
    let loading = $state( true );
    let error = $state<string | null>( null );
    let latest = 0;

    /**
     * Asks the API for the statistics of a period, keeping the answer only if no newer request was sent meanwhile.
     *
     * @param period Days the statistics cover.
     * @param reader Request the card was given.
     * @author Claude
     */
    const load = async ( period: StatisticsDays, reader: typeof read ): Promise<void> =>
    {
        const request = ++latest;

        loading = true;

        const result = await reader( period );

        if ( request !== latest )
        {
            return;
        }

        loading = false;

        if ( result.ok )
        {
            data = result.data;
            error = null;
        }
        else
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
        }
    };

    $effect( () =>
    {
        const period = days;
        const reader = read;

        untrack( () => void load( period, reader ) );
    } );
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <div class="min-w-0">
            <Heading class="font-semibold text-zinc-950 dark:text-zinc-50 text-base" tag="h2" id={titleId}>{title}</Heading>

            <P class="mt-1 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{lead}</P>
        </div>

        <PeriodPicker bind:days />
    </div>

    <div class={[ "grid content-start gap-8 p-4", data === null && loading && "min-h-dvh" ]} aria-busy={loading}>
        {#if error}
            <div class="grid justify-items-start gap-3">
                <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                    <Icon name="error" class="mt-0.5 size-3.5" />
                    {error}
                </P>

                <Button class="gap-2" size="sm" color="alternative" disabled={loading} onclick={() => void load( days, read )}>
                    <Icon name="refresh" class="size-3.5" />
                    {m.common_retry()}
                </Button>
            </div>
        {/if}

        {#if data === null}
            {#if loading}
                <P class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400" role="status">
                    <Spinner size="4" color="gray" />
                    {m.statistics_loading()}
                </P>
            {/if}
        {:else}
            <div class="grid gap-8 transition-opacity duration-200 {loading ? "opacity-60" : ""}">
                {@render children( data )}
            </div>
        {/if}
    </div>
</section>
