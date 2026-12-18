<script lang="ts">
    /**
     * One created link: the short link and its target, the rules it follows, its copy and share buttons, and a
     * details panel with its QR code, its API key and its webhook secret. The panel of the first link starts open so
     * the secrets shown only once are in view. Both links open in a new tab, so following one never closes the page
     * holding those secrets. The short link prefix depends on the host serving the site, so it is read once mounted.
     * The target link is 24px tall, the smallest target WCAG 2.2 allows, since it sits right under the short link on
     * a phone. The expand button is 34px square, the height of the xs text buttons beside it.
     * A link with an API key offers its management page in a new tab, the slug filled in from the address: the key
     * never goes into an address, so the reader pastes it there, and the results stay open behind.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import QrCode from "./QrCode.svelte";
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import ShareMenu from "./ShareMenu.svelte";
    import SecretRow from "./SecretRow.svelte";
    import * as m from "#lib/locales/messages.js";
    import { isHttpUrl } from "#lib/utils/url.js";
    import type { Link } from "#lib/api/types.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import { shortUrl, shortUrlPrefix } from "#lib/utils/links.js";
    import { formatApiDate, formatNumber } from "#lib/utils/format.js";

    let { link, open = false }: { link: Link; open?: boolean } = $props();

    let expanded = $derived( open );
    let prefix = $state( "/redirect/" );

    const url = $derived( shortUrl( link.slug ) );
    const detailsId = $props.id();
    const options = $derived( link.options );
    const isSafeTarget = $derived( isHttpUrl( link.url ) );
    const manageUrl = $derived( resolve( `/manage?link=${ encodeURIComponent( link.slug ) }` ) );

    const facts = $derived( [
        options.passwordProtected ? m.common_password() : null,
        options.maxVisits === null
            ? null
            : m.results_fact_visits( { visits: formatNumber( options.visits ), max: formatNumber( options.maxVisits ) } ),
        options.expiresAt ? m.results_fact_expires( { date: formatApiDate( options.expiresAt ) } ) : null
    ].filter( ( fact ) => fact !== null ) );

    onMount( () =>
    {
        prefix = shortUrlPrefix();
    } );
</script>

<li class="border-b md:col-span-full md:grid md:grid-cols-subgrid border-zinc-200 px-4 py-3 last:border-b-0 dark:border-zinc-800">
    <div class="grid items-center gap-3 md:col-span-full md:grid-cols-subgrid">
        <div class="min-w-0">
            <a
                class="font-mono font-medium text-primary-700 hover:underline dark:text-primary-400"
                href={url}
                target="_blank"
                rel="external noopener noreferrer"
            >
                <span class="text-zinc-600 dark:text-zinc-400">{prefix}</span>{link.slug}
            </a>

            {#if isSafeTarget}
                <a
                    class="block truncate py-0.5 text-sm text-zinc-600 hover:underline dark:text-zinc-400"
                    href={link.url}
                    target="_blank"
                    rel="external noopener noreferrer"
                >
                    {link.url}
                </a>
            {:else}
                <span class="block truncate py-0.5 text-sm text-zinc-600 dark:text-zinc-400">{link.url}</span>
            {/if}
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <Badge color="green" rounded>{m.common_active()}</Badge>

            {#each facts as fact ( fact )}
                <Badge class={NEUTRAL_BADGE} color="gray" rounded>{fact}</Badge>
            {:else}
                <span class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_fact_none()}</span>
            {/each}
        </div>

        <div class="flex gap-1.5 md:justify-end">
            <CopyButton text={url} label={m.common_copy()} />

            <ShareMenu {url} slug={link.slug} />

            <Button
                class="size-11 p-0 sm:size-8.5"
                size="xs"
                color="alternative"
                onclick={() => ( expanded = !expanded )}
                aria-expanded={expanded}
                aria-controls={detailsId}
                aria-label={expanded ? m.results_details_hide( { slug: link.slug } ) : m.results_details_show( { slug: link.slug } )}
            >
                <Icon name={expanded ? "chevronUp" : "chevronDown"} />
            </Button>
        </div>
    </div>

    {#if expanded}
        <div
            class="mt-3 grid gap-5 md:col-span-full rounded-lg border border-zinc-200 bg-zinc-50 p-3.5 sm:grid-cols-[auto_minmax(0,1fr)] dark:border-zinc-800 dark:bg-zinc-950/60"
            id={detailsId}
        >
            <QrCode {url} slug={link.slug} />

            <div class="grid content-start gap-3">
                {#if options.apiKey || options.webhook?.secret}
                    <dl class="grid gap-2">
                        {#if options.apiKey}
                            <SecretRow label={m.results_api_key()} value={options.apiKey} slug={link.slug} />
                        {/if}

                        {#if options.webhook?.secret}
                            <SecretRow label={m.results_webhook_secret()} value={options.webhook.secret} slug={link.slug} />
                        {/if}
                    </dl>
                {:else}
                    <P class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_no_secret()}</P>
                {/if}

                {#if options.apiKey}
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <Button
                            class="gap-1.5"
                            size="xs"
                            color="alternative"
                            href={manageUrl}
                            target="_blank"
                            rel="noopener"
                            aria-label={m.results_manage_label( { slug: link.slug } )}
                        >
                            <Icon name="key" class="size-3.5" />
                            {m.results_manage()}
                        </Button>

                        <span class="text-xs text-zinc-600 dark:text-zinc-400">{m.results_manage_help()}</span>
                    </div>
                {/if}
            </div>
        </div>
    {/if}
</li>
