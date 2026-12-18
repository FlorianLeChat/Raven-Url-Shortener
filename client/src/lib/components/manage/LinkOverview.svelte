<script lang="ts">
    /**
     * What a managed link is now: its short link with a copy button, its target address, its states, and a list of
     * facts (UUID, dates, the expiration of its management key, visits). The target address is printed as text, never as a
     * link: the page only manages it. The short link is built in the browser, since the address of the site is unknown
     * at build time, and shows without its scheme, as on the results of the shortener, while the copy button copies it
     * whole. It wraps between its prefix and its slug before it breaks anywhere. The UUID is set in mono small
     * to fit the side column and may break anywhere; a date or a count wraps between words only, so a time never
     * splits at its colon.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import LinkBadges from "./LinkBadges.svelte";
    import type { Link } from "#lib/api/types.js";
    import * as m from "#lib/locales/messages.js";
    import { shortUrlPrefix } from "#lib/utils/links.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import { formatApiDate, formatNumber } from "#lib/utils/format.js";

    let { link }: { link: Link } = $props();

    const titleId = $props.id();

    let prefix = $state( "/redirect/" );
    let scheme = $state( "" );

    const visits = $derived( link.options.maxVisits === null
        ? formatNumber( link.options.visits )
        : m.manage_fact_visits_limit( { visits: formatNumber( link.options.visits ), max: formatNumber( link.options.maxVisits ) } ) );

    const facts = $derived( [
        { label: m.manage_fact_id(), value: link.id, isMachine: true, isSmall: true },
        { label: m.common_created(), value: formatApiDate( link.createdAt ), isMachine: false },
        { label: m.common_updated(), value: link.updatedAt ? formatApiDate( link.updatedAt ) : null, isMachine: false },
        { label: m.manage_fact_expires(), value: link.options.expiresAt ? formatApiDate( link.options.expiresAt ) : null, isMachine: false },
        { label: m.manage_fact_api_key_expires(), value: link.options.apiKeyExpiresAt ? formatApiDate( link.options.apiKeyExpiresAt ) : null, isMachine: false },
        { label: m.common_visits(), value: visits, isMachine: false },
        { label: m.common_password(), value: link.options.passwordProtected ? m.common_yes() : m.common_no(), isMachine: false }
    ] );

    onMount( () =>
    {
        prefix = shortUrlPrefix();
        scheme = `${ location.protocol }//`;
    } );
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <div class="min-w-0">
            <Heading class="font-mono font-medium wrap-anywhere text-primary-700 dark:text-primary-400 text-base" tag="h2" id={titleId}>
                <span class="text-zinc-600 dark:text-zinc-400">{prefix}</span><wbr />{link.slug}
            </Heading>

            <P class="mt-1 text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{link.url}</P>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <LinkBadges {link} />

            <CopyButton text={`${ scheme }${ prefix }${ link.slug }`} label={m.common_copy()} />
        </div>
    </div>

    <dl class="px-4 py-1 text-sm">
        {#each facts as fact ( fact.label )}
            {#if fact.value}
                <div class="flex justify-between gap-3 border-b border-zinc-200 py-2.5 last:border-b-0 dark:border-zinc-800">
                    <dt class="text-zinc-600 dark:text-zinc-400">{fact.label}</dt>

                    <dd class={[ "min-w-0 text-end font-medium text-zinc-950 tabular-nums dark:text-zinc-50", fact.isMachine ? "font-mono break-all" : "text-balance", "isSmall" in fact && "text-xs" ]}>
                        {fact.value}
                    </dd>
                </div>
            {/if}
        {/each}
    </dl>
</section>
