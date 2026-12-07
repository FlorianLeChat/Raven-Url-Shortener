<script lang="ts">
    /**
     * Top bar of the site: the raven mark of the emails and the name, the links to the shortener and to the API documentation, the language
     * switch and the theme switch. The link management page is not built yet, so its entry is disabled and
     * marked "soon". From the `lg` breakpoint the links sit in the bar; below it they would wrap, so a menu
     * button opens them in a Flowbite dropdown. The links themselves are hand-written: the Flowbite navbar
     * gives its `<nav>` no accessible name and renders a link without `href` as a presentational button.
     * The content sits in the same column as the page below, so the name lines up with the titles at every
     * width. The bar sticks to the top of the viewport on the opaque page background, so the page scrolls under it.
     * It is named for view transitions, so a navigation changes the page under it while it stays still.
     * Below `lg` the controls are touch targets of 40px; under 368px the name would push them out of the bar, so it
     * is hidden visually and the raven mark alone leads home, still named for assistive technologies.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { asset, resolve } from "$app/paths";
    import * as m from "#lib/locales/messages.js";
    import ThemeToggle from "./ThemeToggle.svelte";
    import { PUBLIC_API_URL } from "$app/env/public";
    import LocaleToggle from "./LocaleToggle.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Dropdown from "flowbite-svelte/Dropdown.svelte";
    import DropdownItem from "flowbite-svelte/DropdownItem.svelte";
    import DropdownGroup from "flowbite-svelte/DropdownGroup.svelte";

    const navLink = [
        "rounded-md px-2.5 py-1.5 whitespace-nowrap text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950",
        "dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-50",
        "aria-[current=page]:font-medium aria-[current=page]:text-zinc-950 dark:aria-[current=page]:text-zinc-50"
    ];
    const menuItem = "flex items-center gap-2 px-4 py-2 aria-[current=page]:font-medium dark:hover:bg-zinc-700";
    const shortenPath = resolve( "/shorten" );
    const apiDocumentationUrl = `${ PUBLIC_API_URL }/docs`;
    const isShortenPage = $derived( page.url.pathname === shortenPath );

    let isMenuOpen = $state( false );

    /**
     * Closes the menu once a link is followed, since a client-side navigation keeps the focus inside it.
     *
     * @author Claude
     */
    const closeMenu = (): void =>
    {
        isMenuOpen = false;
    };
</script>

<header class="sticky top-0 z-40 [view-transition-name:site-header] border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
    <div class="mx-auto flex h-14 w-[min(65rem,100%-2rem)] items-center gap-3 sm:gap-6">
        <a class="flex min-h-10 items-center gap-2.5 font-semibold whitespace-nowrap" href={resolve( "/" )}>
            <img class="size-7 rounded-lg" src={asset( "assets/images/raven.png" )} alt="" width="28" height="28" />
            <span class="max-[23rem]:sr-only">{m.common_site_name()}</span>
        </a>

        <nav class="hidden items-center gap-1 text-sm lg:flex" aria-label={m.header_navigation()}>
            <a class={navLink} href={shortenPath} aria-current={isShortenPage ? "page" : undefined}>
                {m.header_shorten()}
            </a>

            <Button
                class="gap-2 border-0 bg-transparent px-2.5 py-1.5 font-normal whitespace-nowrap dark:bg-transparent"
                size="sm"
                color="alternative"
                disabled
            >
                {m.header_manage()}
                <Badge color="gray" rounded>{m.header_soon()}</Badge>
            </Button>

            <a class={navLink} href={apiDocumentationUrl} target="_blank" rel="external noopener noreferrer">
                {m.header_api_documentation()}
            </a>
        </nav>

        <div class="ms-auto flex items-center gap-1 sm:gap-1.5">
            <div class="lg:hidden">
                <Button class="size-10 p-0" size="sm" color="light" aria-label={m.header_menu()} aria-expanded={isMenuOpen}>
                    <Icon name="menu" />
                </Button>

                <Dropdown
                    class="w-64 border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800"
                    placement="bottom-end"
                    role="dialog"
                    aria-label={m.header_navigation()}
                    bind:isOpen={isMenuOpen}
                >
                    <nav aria-label={m.header_navigation()}>
                        <DropdownGroup>
                            <DropdownItem
                                class={menuItem}
                                href={shortenPath}
                                aria-current={isShortenPage ? "page" : undefined}
                                onclick={closeMenu}
                            >
                                {m.header_shorten()}
                            </DropdownItem>

                            <DropdownItem
                                class="flex items-center gap-2 px-4 py-2 text-zinc-500 hover:bg-transparent dark:text-zinc-400 dark:hover:bg-transparent"
                                aria-disabled="true"
                            >
                                {m.header_manage()}
                                <Badge color="gray" rounded>{m.header_soon()}</Badge>
                            </DropdownItem>

                            <DropdownItem
                                class={menuItem}
                                href={apiDocumentationUrl}
                                target="_blank"
                                rel="external noopener noreferrer"
                                onclick={closeMenu}
                            >
                                {m.header_api_documentation()}
                            </DropdownItem>
                        </DropdownGroup>
                    </nav>
                </Dropdown>
            </div>

            <LocaleToggle />
            <ThemeToggle />
        </div>
    </div>
</header>
