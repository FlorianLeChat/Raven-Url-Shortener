<script lang="ts">
    /**
     * One created link: the short link and its target, the rules it follows, its copy and share buttons, and a
     * details panel with its QR code, its API key and its webhook secret. The panel of the first link starts open so
     * the secrets shown only once are in view. Both links open in a new tab, so following one never closes the page
     * holding those secrets. The target link is 24px tall, the smallest target WCAG 2.2 allows, since it sits right
     * under the short link on a phone. The expand button is 34px square, the height of the xs text buttons beside it.
     *
     * @author Claude
     */
    import QrCode from "./QrCode.svelte";
    import ShareMenu from "./ShareMenu.svelte";
    import SecretRow from "./SecretRow.svelte";
    import * as m from "#lib/locales/messages.js";
    import { isHttpUrl } from "#lib/utils/url.js";
    import type { Link } from "#lib/api/types.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import { shortUrl, shortUrlPrefix } from "#lib/utils/links.js";
    import { formatApiDate, formatNumber } from "#lib/utils/format.js";

    let { link, open = false }: { link: Link; open?: boolean } = $props();

    let expanded = $derived( open );

    const url = $derived( shortUrl( link.slug ) );
    const prefix = shortUrlPrefix();
    const detailsId = $props.id();
    const options = $derived( link.options );
    const isSafeTarget = $derived( isHttpUrl( link.url ) );

    const facts = $derived( [
        options.passwordProtected ? m.results_fact_password() : null,
        options.maxVisits === null
            ? null
            : m.results_fact_visits( { visits: formatNumber( options.visits ), max: formatNumber( options.maxVisits ) } ),
        options.expiresAt ? m.results_fact_expires( { date: formatApiDate( options.expiresAt ) } ) : null
    ].filter( ( fact ) => fact !== null ) );
</script>

<li class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
    <div class="grid items-center gap-3 md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_6rem_auto]">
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

        <div class="flex flex-wrap gap-1.5">
            {#each facts as fact ( fact )}
                <Badge color="gray" rounded>{fact}</Badge>
            {:else}
                <span class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_fact_none()}</span>
            {/each}
        </div>

        <div>
            <Badge color="green" rounded>{m.results_state_active()}</Badge>
        </div>

        <div class="flex gap-1.5 md:justify-end">
            <CopyButton text={url} label={m.results_copy()} />

            <ShareMenu {url} slug={link.slug} />

            <Button
                class="size-8.5 p-0"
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
            class="mt-3 grid gap-5 rounded-lg border border-zinc-200 bg-zinc-50 p-3.5 sm:grid-cols-[auto_minmax(0,1fr)] dark:border-zinc-800 dark:bg-zinc-950/60"
            id={detailsId}
        >
            <QrCode {url} slug={link.slug} />

            <dl class="grid content-start gap-2">
                {#if options.apiKey}
                    <SecretRow label={m.results_api_key()} value={options.apiKey} slug={link.slug} />
                {/if}

                {#if options.webhook?.secret}
                    <SecretRow label={m.results_webhook_secret()} value={options.webhook.secret} slug={link.slug} />
                {/if}

                {#if !options.apiKey && !options.webhook?.secret}
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_no_secret()}</p>
                {/if}
            </dl>
        </div>
    {/if}
</li>
