<script lang="ts">
    /**
     * Facts about a managed link: its visits under a visit limit, the only ones the API counts on the link itself, or
     * that it has no limit and the visits its statistics hold over the longest period this instance keeps, read once the
     * tab opens; its dates, "Never" standing for no expiration, the expiration of its management key and its UUID, last since
     * only the API and the console read it, with a button to copy it, then its QR code. A date or a count wraps between words only, so a time
     * never splits at its colon; the UUID breaks after its hyphens. The QR code is drawn from the short link, which is built
     * in the browser, so it waits for the page to be mounted, and again when the slug changes.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import { shortUrl } from "#lib/utils/links.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { getLinkStatistics } from "#lib/api/manage.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import QrCode from "#lib/components/results/QrCode.svelte";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import { STATISTICS_PERIODS } from "#lib/config/statistics.js";
    import { formatApiDate, formatNumber } from "#lib/utils/format.js";

    let { link }: { link: Link } = $props();

    const titleId = $props.id();

    let isMounted = $state( false );
    let recent = $state<number | "loading" | "failed">( "loading" );

    const id = $derived( link.id );
    const hasLimit = $derived( link.options.maxVisits !== null );
    const period = $derived( STATISTICS_PERIODS.findLast( ( { days } ) => days <= access.limits.statisticsDays ) ?? STATISTICS_PERIODS[ 0 ] );

    const recentText = $derived.by( () =>
    {
        if ( recent === "loading" )
        {
            return "...";
        }

        return recent === "failed" ? m.manage_fact_unavailable() : formatNumber( recent );
    } );

    const visits = $derived( link.options.maxVisits === null
        ? { label: m.common_visit_limit(), value: m.manage_fact_none() }
        : {
            label: m.common_visits(),
            value: m.manage_fact_visits_limit( { visits: formatNumber( link.options.visits ), max: formatNumber( link.options.maxVisits ) } )
        } );

    const atLimit = $derived( link.options.maxVisitsAction === "delete"
        ? m.manage_fact_visits_after_delete()
        : m.manage_fact_visits_after_expire() );

    const facts = $derived( [
        visits,
        { label: m.manage_fact_visits_after(), value: hasLimit ? atLimit : null },
        { label: m.manage_fact_visits_period( { period: period.label() } ), value: hasLimit ? null : recentText },
        { label: m.common_password(), value: link.options.passwordProtected ? m.common_yes() : m.common_no() },
        { label: m.manage_fact_expires(), value: link.options.expiresAt ? formatApiDate( link.options.expiresAt ) : m.manage_fact_never() },
        { label: m.manage_fact_api_key_expires(), value: link.options.apiKeyExpiresAt ? formatApiDate( link.options.apiKeyExpiresAt ) : null },
        { label: m.common_created(), value: formatApiDate( link.createdAt ) },
        { label: m.common_updated(), value: link.updatedAt ? formatApiDate( link.updatedAt ) : null },
        { label: m.manage_fact_id(), value: link.id, isMachine: true }
    ] as { label: string; value: string | null; isMachine?: boolean }[] );

    $effect( () =>
    {
        if ( hasLimit )
        {
            return;
        }

        let isStale = false;

        recent = "loading";

        void getLinkStatistics( id, manager.key, period.days ).then( ( result ) =>
        {
            if ( !isStale )
            {
                recent = result.ok ? result.data.total : "failed";
            }
        } );

        return () => ( isStale = true );
    } );

    onMount( () =>
    {
        isMounted = true;
    } );
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
            {m.manage_facts_title()}
        </Heading>
    </div>

    <dl class="px-4 py-1 text-sm">
        {#each facts as fact ( fact.label )}
            {#if fact.value}
                <div class="flex items-baseline justify-between gap-3 border-b border-zinc-200 py-2.5 last:border-b-0 dark:border-zinc-800">
                    <dt class="text-zinc-600 dark:text-zinc-400">{fact.label}</dt>

                    <dd class={[ "min-w-0 text-end font-medium text-zinc-950 tabular-nums dark:text-zinc-50", fact.isMachine ? "flex items-center gap-2 font-mono text-xs wrap-anywhere" : "text-balance" ]}>
                        {#if fact.isMachine}
                            {const groups = $derived( fact.value.split( "-" ) );}
                            <span>{#each groups as group, index ( index )}{#if index > 0}-<wbr />{/if}{group}{/each}</span>

                            <span class="shrink-0"><CopyButton text={fact.value} label={m.common_copy_id()} iconOnly /></span>
                        {:else}
                            {fact.value}
                        {/if}
                    </dd>
                </div>
            {/if}
        {/each}
    </dl>

    {#if isMounted}
        <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">
            {#key link.slug}
                <QrCode url={shortUrl( link.slug )} slug={link.slug} />
            {/key}
        </div>
    {/if}
</section>
