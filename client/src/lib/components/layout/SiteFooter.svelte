<script lang="ts">
    /**
     * Bottom bar of the site, in two short lines: the links, then who made the site, with the current year and the
     * version of the API once it answered. The legal documents go by a short name, spelled out on their own page. The link to the links the
     * visitor trusts only shows once there is one, so a choice made once is never lost to sight and a visitor who made
     * none does not read about it. The storage is read again after each navigation, since the warning page and the
     * privacy policy change it. From 1024px both lines share one row. On a phone the links take two columns of 44px
     * targets; from 640px they are 24px tall, the smallest target WCAG accepts without counting the gaps.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import { afterNavigate } from "$app/navigation";
    import * as m from "#lib/locales/messages.js";
    import { readTrust } from "#lib/utils/trust.js";
    import Footer from "flowbite-svelte/Footer.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import FooterLink from "flowbite-svelte/FooterLink.svelte";
    import FooterCopyright from "flowbite-svelte/FooterCopyright.svelte";
    import FooterLinkGroup from "flowbite-svelte/FooterLinkGroup.svelte";
    import { AUTHOR, LEGAL_DOCUMENTS, TRUSTED_LINKS_ID } from "#lib/config/legal.js";

    let trustsLinks = $state( false );

    const links = $derived( [
        { path: resolve( "/help" ), label: m.help_title },
        { path: resolve( "/report" ), label: m.report_page_title },
        { path: resolve( "/server" ), label: m.footer_server },
        ...( trustsLinks ? [ { path: resolve( `/privacy#${ TRUSTED_LINKS_ID }` ), label: m.footer_trusted } ] : [] ),
        ...LEGAL_DOCUMENTS.map( ( { path, shortLabel } ) => ( { path, label: shortLabel } ) )
    ] );

    afterNavigate( () =>
    {
        const trust = readTrust();

        trustsLinks = trust.all || trust.links.length > 0;
    } );
</script>

<Footer class="mt-auto border-t border-zinc-200 bg-transparent p-0 sm:p-0 dark:border-zinc-800 dark:bg-transparent" footerType="socialmedia">
    <div
        class="mx-auto flex w-[min(65rem,100%-2rem)] flex-wrap items-center justify-between gap-x-8 gap-y-3 py-6 text-sm text-zinc-600 dark:text-zinc-400"
    >
        <nav class="max-sm:w-full" aria-label={m.footer_navigation()}>
            <FooterLinkGroup class="flex flex-wrap gap-x-5 gap-y-1 text-zinc-600 max-sm:grid max-sm:grid-cols-2 dark:text-zinc-400">
                {#each links as link ( link.path )}
                    <FooterLink
                        class="me-0 md:me-0"
                        classes={{ link: "block py-3 wrap-anywhere sm:py-0.5 hover:text-zinc-950 hover:underline aria-[current=page]:font-medium aria-[current=page]:text-zinc-950 dark:hover:text-zinc-50 dark:aria-[current=page]:text-zinc-50" }}
                        href={link.path}
                        aria-current={page.url.pathname === link.path ? "page" : undefined}
                    >
                        {link.label()}
                    </FooterLink>
                {/each}
            </FooterLinkGroup>
        </nav>

        <P class="text-sm text-zinc-600 dark:text-zinc-400">
            {m.footer_made_with()}

            <A
                class="inline font-medium text-primary-700 max-sm:py-3 dark:text-primary-400"
                href={AUTHOR.url}
                target="_blank"
                rel="external noopener noreferrer author"
            >
                {AUTHOR.name}
            </A>

            <FooterCopyright
                class="inline text-sm text-zinc-600 tabular-nums sm:text-start dark:text-zinc-400"
                classes={{ bySpan: "hidden" }}
                copyrightMessage=""
            />

            {#if access.version}
                <span aria-hidden="true">·</span>

                <span class="whitespace-nowrap tabular-nums">{access.version}</span>
            {/if}
        </P>
    </div>
</Footer>
