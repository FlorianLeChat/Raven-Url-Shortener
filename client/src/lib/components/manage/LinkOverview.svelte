<script lang="ts">
    /**
     * Facts about a managed link: its visits, its dates, the expiration of its management key and its UUID, last since
     * only the API and the console read it, then its QR code. A date or a count wraps between words only, so a time
     * never splits at its colon; the UUID may break anywhere. The QR code is drawn from the short link, which is built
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
    import QrCode from "#lib/components/results/QrCode.svelte";
    import { formatApiDate, formatNumber } from "#lib/utils/format.js";

    let { link }: { link: Link } = $props();

    const titleId = $props.id();

    let isMounted = $state( false );

    const visits = $derived( link.options.maxVisits === null
        ? formatNumber( link.options.visits )
        : m.manage_fact_visits_limit( { visits: formatNumber( link.options.visits ), max: formatNumber( link.options.maxVisits ) } ) );

    const facts = $derived( [
        { label: m.common_visits(), value: visits },
        { label: m.common_password(), value: link.options.passwordProtected ? m.common_yes() : m.common_no() },
        { label: m.manage_fact_expires(), value: link.options.expiresAt ? formatApiDate( link.options.expiresAt ) : null },
        { label: m.manage_fact_api_key_expires(), value: link.options.apiKeyExpiresAt ? formatApiDate( link.options.apiKeyExpiresAt ) : null },
        { label: m.common_created(), value: formatApiDate( link.createdAt ) },
        { label: m.common_updated(), value: link.updatedAt ? formatApiDate( link.updatedAt ) : null },
        { label: m.manage_fact_id(), value: link.id, isMachine: true }
    ] );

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

                    <dd class={[ "min-w-0 text-end font-medium text-zinc-950 tabular-nums dark:text-zinc-50", fact.isMachine ? "font-mono text-xs break-all" : "text-balance" ]}>
                        {fact.value}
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
