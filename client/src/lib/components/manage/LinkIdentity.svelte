<script lang="ts">
    /**
     * Link being managed, named above its tabs so the reader knows which one they change whatever the tab: its short
     * link, its target address, its states, and the buttons copying and sharing it. The target address is printed as
     * text, never as a link: the page only manages it. The short link is built in the browser, since the address of
     * the site is unknown at build time, and shows without its scheme, as on the results of the shortener, while the
     * copy button copies it whole. It wraps between its prefix, its slug and the name of its server, when the reader
     * hosts it, before it breaks anywhere.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import LinkBadges from "./LinkBadges.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import ShareMenu from "#lib/components/results/ShareMenu.svelte";
    import { shortUrl, shortUrlPrefix, shortUrlSuffix } from "#lib/utils/links.js";

    let { link }: { link: Link } = $props();

    const titleId = $props.id();

    let isMounted = $state( false );

    const prefix = $derived( isMounted ? shortUrlPrefix() : "/redirect/" );
    const suffix = $derived( isMounted ? shortUrlSuffix() : "" );
    const url = $derived( isMounted ? shortUrl( link.slug ) : "" );

    onMount( () =>
    {
        isMounted = true;
    } );
</script>

<section class="mt-6 flex flex-wrap items-start justify-between gap-x-6 gap-y-3" aria-labelledby={titleId}>
    <div class="min-w-0">
        <Heading class="font-mono text-lg font-medium wrap-anywhere text-primary-700 dark:text-primary-400" tag="h2" id={titleId}>
            <span class="text-zinc-600 dark:text-zinc-400">{prefix}</span><wbr />{link.slug}<wbr /><span class="text-zinc-600 dark:text-zinc-400">{suffix}</span>
        </Heading>

        <P class="mt-0.5 text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{link.url}</P>
    </div>

    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <LinkBadges {link} />

        <div class="flex gap-1.5">
            <CopyButton text={url} label={m.common_copy()} name={m.common_named_action( { action: m.common_copy(), name: link.slug } )} />

            <ShareMenu {url} slug={link.slug} />
        </div>
    </div>
</section>
