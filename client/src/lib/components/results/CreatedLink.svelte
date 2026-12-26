<script lang="ts">
    /**
     * One created link: the short link and its target, the rules it follows, its copy and share buttons, and a details
     * panel with its QR code, its API key and its webhook secret. The panel of the first link starts open so the
     * secrets shown only once are in view. A link held by a server the reader hosts ends on the name of that server,
     * muted like the prefix. Both links open in a new tab, so following one never closes the page holding those
     * secrets. The short link prefix depends on the host serving the site, so it is read once mounted. Both links are
     * 24px tall, the smallest target WCAG 2.2 allows, since one sits right under the other, and 44px on a phone, where
     * the target address wraps instead of being cut. The expand button is 34px square, the height of the xs text
     * buttons beside it. A link sharing a new API key shows it like the first one, though only the answer creating that
     * one carried it. A link with an API key offers its management page in a new tab, which opens the link at once:
     * this tab hands it the key, never through an address (see `openWithKey`), and the results stay open behind. A link
     * that joined a key the reader holds offers the same page, without showing that key, which the reader types there.
     * The only link created (`isOnly`) is what the reader came for: its copy button names the link, and is the primary
     * one of the page (`isMain`) unless secrets are left to save.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import QrCode from "./QrCode.svelte";
    import { resolve } from "$app/paths";
    import SecretRow from "./SecretRow.svelte";
    import ShareMenu from "./ShareMenu.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import { isHttpUrl } from "#lib/utils/url.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { openWithKey } from "#lib/utils/key-handover.js";
    import { remembered } from "#lib/state/remembered.svelte.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import RememberKey from "#lib/components/ui/RememberKey.svelte";
    import { formatApiDate, formatNumber } from "#lib/utils/format.js";
    import { shortUrl, shortUrlPrefix, shortUrlSuffix } from "#lib/utils/links.js";

    let {
        id,
        link,
        apiKey,
        joined = false,
        isOneOfMany = false,
        open = false,
        isOnly = false,
        isMain = false
    }: {
        id: string;
        link: Link;
        apiKey: string | null;
        joined?: boolean;
        isOneOfMany?: boolean;
        open?: boolean;
        isOnly?: boolean;
        isMain?: boolean;
    } = $props();

    let expanded = $derived( open );
    let prefix = $state( "/redirect/" );
    let suffix = $state( "" );

    const url = $derived( shortUrl( link.slug ) );
    const detailsId = $props.id();
    const options = $derived( link.options );
    const isSafeTarget = $derived( isHttpUrl( link.url ) );
    const manageUrl = $derived( resolve( `/manage?link=${ encodeURIComponent( link.slug ) }` ) );

    const isRemembered = $derived( remembered.has( link.id ) );

    /**
     * Has this device remember the link and its key, or forget them.
     *
     * @param remembers Whether the reader ticked the box.
     * @author Claude
     */
    const remember = ( remembers: boolean ): void =>
    {
        if ( remembers && apiKey )
        {
            remembered.remember( link, apiKey );
        }
        else
        {
            remembered.forget( link.id );
        }
    };

    /**
     * Opens the management page in a new tab, signed in with the key of the link. A click that asks the browser for
     * something else, such as a new window, and a link whose key is not here follow the address, which asks for the
     * key.
     *
     * @param event Click on the button.
     * @author Claude
     */
    const manage = ( event: MouseEvent ): void =>
    {
        const isPlain = !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;

        if ( isPlain && apiKey && openWithKey( manageUrl, apiKey ) )
        {
            event.preventDefault();
        }
    };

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
        suffix = shortUrlSuffix();
    } );
</script>

<li class="border-b md:col-span-full md:grid md:grid-cols-subgrid border-zinc-200 px-4 py-3 last:border-b-0 dark:border-zinc-800">
    <div class="grid grid-cols-[minmax(0,1fr)] items-center gap-3 md:col-span-full md:grid-cols-subgrid">
        <div class="min-w-0">
            <a
                {id}
                class="inline-block py-0.5 font-mono font-medium max-sm:py-2.5 wrap-anywhere text-primary-700 hover:underline dark:text-primary-400"
                href={url}
                target="_blank"
                rel="external noopener noreferrer"
            >
                <span class="text-zinc-600 dark:text-zinc-400">{prefix}</span><wbr />{link.slug}<wbr /><span class="text-zinc-600 dark:text-zinc-400">{suffix}</span>
            </a>

            {#if isSafeTarget}
                <a
                    class="block truncate py-0.5 text-sm text-zinc-600 hover:underline max-sm:py-3 max-sm:wrap-anywhere max-sm:whitespace-normal dark:text-zinc-400"
                    href={link.url}
                    title={link.url}
                    target="_blank"
                    rel="external noopener noreferrer"
                >
                    {link.url}
                </a>
            {:else}
                <span class="block truncate py-0.5 text-sm text-zinc-600 max-sm:wrap-anywhere max-sm:whitespace-normal dark:text-zinc-400" title={link.url}>{link.url}</span>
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

        <div class="flex gap-1.5 max-md:flex-wrap md:justify-end">
            <CopyButton
                text={url}
                label={isOnly ? m.results_copy_link() : m.common_copy()}
                color={isMain ? "primary" : "alternative"}
                name={m.common_named_action( { action: isOnly ? m.results_copy_link() : m.common_copy(), name: link.slug } )}
            />

            <ShareMenu {url} slug={link.slug} />

            <Button
                class="size-11 p-0 sm:size-8.5"
                size="xs"
                color="alternative"
                onclick={() => ( expanded = !expanded )}
                aria-expanded={expanded}
                aria-controls={expanded ? detailsId : undefined}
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

            <div class="grid grid-cols-[minmax(0,1fr)] content-start gap-3">
                {#if apiKey || options.webhook?.secret}
                    <dl class="grid gap-2">
                        {#if apiKey}
                            <SecretRow label={m.results_api_key()} value={apiKey} slug={link.slug} />
                        {/if}

                        {#if options.webhook?.secret}
                            <SecretRow label={m.results_webhook_secret()} value={options.webhook.secret} slug={link.slug} />
                        {/if}
                    </dl>
                {/if}

                {#if apiKey && !isOneOfMany}
                    <RememberKey bind:checked={() => isRemembered, remember} />
                {/if}

                {#if apiKey || joined}
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <Button
                            class="min-h-11 gap-1.5 sm:min-h-0"
                            size="xs"
                            color="alternative"
                            href={manageUrl}
                            target="_blank"
                            rel="noopener"
                            onclick={manage}
                            aria-label={m.results_manage_label( { slug: link.slug } )}
                        >
                            <Icon name="key" class="size-3.5" />
                            {m.results_manage()}
                            <NewTabMark />
                        </Button>

                        <span class="text-xs text-zinc-600 dark:text-zinc-400">{apiKey ? m.results_manage_help_signed_in() : m.results_manage_help()}</span>
                    </div>
                {/if}
            </div>
        </div>
    {/if}
</li>
