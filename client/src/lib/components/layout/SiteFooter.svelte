<script lang="ts">
    /**
     * Bottom bar of the site, worded as on the Next.js site: the copyright with the version of the application, the
     * credit to the developer, the ALTCHA notice when the anti-robot check is enabled, and the links to the legal
     * notice, the terms of use and the privacy policy. Its content sits in the page column, like the header. The legal
     * links are 32px tall on a phone and 24px from 640px, the smallest target WCAG accepts without counting the gaps.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Footer from "flowbite-svelte/Footer.svelte";
    import FooterLink from "flowbite-svelte/FooterLink.svelte";
    import FooterLinkGroup from "flowbite-svelte/FooterLinkGroup.svelte";
    import FooterCopyright from "flowbite-svelte/FooterCopyright.svelte";
    import { PUBLIC_VERSION, PUBLIC_CAPTCHA_ENABLED } from "$app/env/public";
    import { AUTHOR, ALTCHA_URL, LEGAL_DOCUMENTS } from "#lib/config/legal.js";
</script>

<Footer class="mt-auto border-t p-0 sm:p-0 border-zinc-200 bg-transparent dark:border-zinc-800 dark:bg-transparent" footerType="socialmedia">
    <div
        class="mx-auto flex w-[min(65rem,100%-2rem)] flex-col gap-4 py-6 text-sm text-zinc-600 sm:flex-row sm:items-start sm:justify-between dark:text-zinc-400"
    >
        <div class="grid max-w-prose gap-1">
            <P class="text-sm text-zinc-600 dark:text-zinc-400">
                <FooterCopyright
                    class="inline text-sm text-zinc-600 sm:text-start dark:text-zinc-400"
                    classes={{ bySpan: "ms-0" }}
                    by={`${ m.common_site_name() }.`}
                    copyrightMessage={m.footer_rights()}
                />

                <span class="whitespace-nowrap tabular-nums">{m.footer_version( { version: PUBLIC_VERSION } )}</span>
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

            {#if PUBLIC_CAPTCHA_ENABLED}
                <P class="text-xs text-zinc-600 dark:text-zinc-400">
                    {m.footer_captcha_before()}
                    <A
                        class="font-medium text-primary-700 dark:text-primary-400"
                        href={ALTCHA_URL}
                        target="_blank"
                        rel="external noopener noreferrer"
                    >ALTCHA</A>{m.footer_captcha_after()}
                </P>
            {/if}
        </div>

        <nav class="shrink-0" aria-label={m.footer_navigation()}>
            <FooterLinkGroup class="flex flex-wrap gap-x-5 gap-y-0 text-zinc-600 sm:gap-y-1 dark:text-zinc-400">
                {#each LEGAL_DOCUMENTS as link ( link.path )}
                    <FooterLink
                        class="me-0 md:me-0"
                        classes={{ link: "inline-block py-1.5 sm:py-0.5 hover:text-zinc-950 hover:underline aria-[current=page]:font-medium aria-[current=page]:text-zinc-950 dark:hover:text-zinc-50 dark:aria-[current=page]:text-zinc-50" }}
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
