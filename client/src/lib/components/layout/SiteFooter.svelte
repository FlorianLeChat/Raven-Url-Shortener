<script lang="ts">
    /**
     * Bottom bar of the site, worded as on the Next.js site: the copyright with the version of the API, once it
     * answered, the credit to the developer on its own line, the way to the server page for a reader who hosts the API
     * and has not connected it yet, and the links to the report page, to the links the visitor trusts and to the three
     * legal documents. The ALTCHA notice shows on the pages that run the anti-robot check alone, when the administrator
     * turned it on. Its content sits in the page column, like the header, the legal links beside the lines from 1024px
     * and under them on smaller screens, where French would squeeze both, in two columns on a phone. The legal links
     * are 44px tall on a phone and 24px from 640px, the smallest target WCAG accepts without counting the gaps.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Footer from "flowbite-svelte/Footer.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { server } from "#lib/state/api-server.svelte.js";
    import FooterLink from "flowbite-svelte/FooterLink.svelte";
    import FooterCopyright from "flowbite-svelte/FooterCopyright.svelte";
    import FooterLinkGroup from "flowbite-svelte/FooterLinkGroup.svelte";
    import { AUTHOR, ALTCHA_URL, LEGAL_DOCUMENTS, TRUSTED_LINKS_ID } from "#lib/config/legal.js";

    const CAPTCHA_ROUTES: ( string | null )[] = [ "/shorten", "/report", "/redirect/[identifier=identifier]" ];

    const links = [
        { path: resolve( "/report" ), label: m.report_page_title },
        { path: resolve( `/privacy#${ TRUSTED_LINKS_ID }` ), label: m.privacy_trusted_title },
        ...LEGAL_DOCUMENTS
    ];

    const showsCaptcha = $derived( access.captchaEnabled && CAPTCHA_ROUTES.includes( page.route.id ) );
</script>

<Footer class="mt-auto border-t p-0 sm:p-0 border-zinc-200 bg-transparent dark:border-zinc-800 dark:bg-transparent" footerType="socialmedia">
    <div
        class="mx-auto flex w-[min(65rem,100%-2rem)] flex-col gap-4 py-6 text-sm text-zinc-600 lg:flex-row lg:items-start lg:justify-between dark:text-zinc-400"
    >
        <div class="grid min-w-0 flex-1 gap-1">
            <P class="text-sm text-zinc-600 dark:text-zinc-400">
                <FooterCopyright
                    class="inline text-sm text-zinc-600 sm:text-start dark:text-zinc-400"
                    classes={{ bySpan: "ms-0" }}
                    by={`${ m.common_site_name() }.`}
                    copyrightMessage={m.footer_rights()}
                />

                {#if access.version}
                    <span class="whitespace-nowrap tabular-nums">{m.footer_version( { version: access.version } )}</span>
                {/if}
            </P>

            <P class="text-sm text-zinc-600 dark:text-zinc-400">
                {m.footer_made_with()}
                <A
                    class="font-medium text-primary-700 dark:text-primary-400"
                    href={AUTHOR.url}
                    target="_blank"
                    rel="external noopener noreferrer author"
                >
                    {AUTHOR.name}
                </A>
            </P>

            {#if server.chosen === null}
                <P class="text-sm text-zinc-600 dark:text-zinc-400">
                    {m.footer_server()}
                    <A class="inline font-medium whitespace-nowrap text-primary-700 max-sm:py-2 dark:text-primary-400" href={resolve( "/server" )}>
                        {m.footer_server_link()}
                    </A>
                </P>
            {/if}

            {#if showsCaptcha}
                <P class="text-xs text-zinc-600 dark:text-zinc-400">
                    {m.footer_captcha_before()}
                    <A
                        class="inline font-medium text-primary-700 dark:text-primary-400"
                        href={ALTCHA_URL}
                        target="_blank"
                        rel="external noopener noreferrer"
                    >ALTCHA</A>{m.footer_captcha_after()}
                </P>
            {/if}
        </div>

        <nav class="lg:max-w-1/2 lg:shrink-0" aria-label={m.footer_navigation()}>
            <FooterLinkGroup class="flex flex-wrap gap-x-5 gap-y-0 max-sm:grid max-sm:grid-cols-2 text-zinc-600 sm:gap-y-1 lg:justify-end dark:text-zinc-400">
                {#each links as link ( link.path )}
                    <FooterLink
                        class="me-0 md:me-0"
                        classes={{ link: "inline-block py-3 sm:py-0.5 hover:text-zinc-950 hover:underline aria-[current=page]:font-medium aria-[current=page]:text-zinc-950 dark:hover:text-zinc-50 dark:aria-[current=page]:text-zinc-50" }}
                        href={link.path}
                        aria-current={page.url.pathname === link.path ? "page" : undefined}
                    >
                        {link.label()}
                    </FooterLink>
                {/each}
            </FooterLinkGroup>
        </nav>
    </div>
</Footer>
