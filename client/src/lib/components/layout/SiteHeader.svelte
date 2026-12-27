<script lang="ts">
    /**
     * Top bar of the site: the raven mark of the emails and the name, the links to the shortener, to the management
     * page, to the help and to the API documentation, the language menu and the theme switch. From the `lg` breakpoint
     * the links sit in the bar; below it they would wrap, so a menu button opens them in a Flowbite dropdown, without
     * its fade (see LocaleMenu). The links themselves, the home link included, are hand-written: they are not text
     * links, which the Flowbite `A` would style and underline, and the Flowbite navbar gives its `<nav>` no accessible
     * name and renders a link without `href` as a presentational button. The content sits in the same column as the
     * page below, so the name lines up with the titles at every width. The bar sticks to the top of the viewport on the
     * opaque page background, so the page scrolls under it. It is named for view transitions, so a navigation changes
     * the page under it while it stays still. Below `lg` the controls are touch targets of 44px; under 640px the name
     * is set smaller, so the bar holds on one line; under 368px it would still push them out, so it is hidden visually
     * and the raven mark alone leads home, still named for assistive technologies. The links to the management page
     * reload the document once an analytics tracker started, so none runs there (see AnalyticsScripts).
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { asset, resolve } from "$app/paths";
    import LocaleMenu from "./LocaleMenu.svelte";
    import * as m from "#lib/locales/messages.js";
    import ThemeToggle from "./ThemeToggle.svelte";
    import { Menu } from "#lib/utils/menu.svelte.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Dropdown from "flowbite-svelte/Dropdown.svelte";
    import { tracker } from "#lib/state/tracker.svelte.js";
    import { server } from "#lib/state/api-server.svelte.js";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import DropdownItem from "flowbite-svelte/DropdownItem.svelte";
    import DropdownGroup from "flowbite-svelte/DropdownGroup.svelte";

    const navLink = [
        "rounded-md px-2.5 py-1.5 whitespace-nowrap text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950",
        "dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-50",
        "aria-[current=page]:text-zinc-950 dark:aria-[current=page]:text-zinc-50",
        "aria-[current=page]:underline aria-[current=page]:decoration-primary-600 aria-[current=page]:decoration-2",
        "aria-[current=page]:underline-offset-8 dark:aria-[current=page]:decoration-primary-400"
    ];
    const menuItem = "flex items-center gap-2 px-4 py-3 aria-[current=page]:font-semibold dark:hover:bg-zinc-700";
    const shortenPath = resolve( "/shorten" );
    const managePath = resolve( "/manage" );
    const helpPath = resolve( "/help" );
    const apiDocumentationUrl = $derived( `${ server.url }/docs` );
    const isShortenPage = $derived( page.url.pathname === shortenPath );
    const isManagePage = $derived( page.url.pathname === managePath );
    const isHelpPage = $derived( page.url.pathname === helpPath );

    const menuId = $props.id();
    const menu = new Menu( menuId );

    /**
     * Closes the menu once a link is followed, since a client-side navigation keeps the focus inside it.
     *
     * @author Claude
     */
    const closeMenu = (): void =>
    {
        menu.isOpen = false;
    };
</script>

<header class="sticky top-0 z-40 [view-transition-name:site-header] border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
    <div class="mx-auto flex min-h-14 w-[min(65rem,100%-2rem)] flex-wrap items-center gap-3 sm:gap-6">
        <a class="flex min-h-11 min-w-11 items-center gap-2 text-sm font-semibold sm:gap-2.5 sm:text-base" href={resolve( "/" )}>
            <img class="size-7 rounded-lg" src={asset( "assets/images/raven.png" )} alt="" width="28" height="28" />
            <span class="max-[23rem]:sr-only">{m.common_site_name()}</span>
        </a>

        <nav class="hidden items-center gap-1 text-sm lg:flex" aria-label={m.header_navigation()}>
            <a class={navLink} href={shortenPath} aria-current={isShortenPage ? "page" : undefined}>
                {m.header_shorten()}
            </a>

            <a
                class={navLink}
                href={managePath}
                data-sveltekit-reload={tracker.hasStarted}
                aria-current={isManagePage ? "page" : undefined}
            >
                {m.header_manage()}
            </a>

            <a class={navLink} href={helpPath} aria-current={isHelpPage ? "page" : undefined}>
                {m.help_title()}
            </a>

            <a class={navLink} href={apiDocumentationUrl} target="_blank" rel="external noopener noreferrer">
                {m.header_api_documentation()}
                <NewTabMark />
            </a>
        </nav>

        <div class="ms-auto flex items-center gap-1 sm:gap-1.5">
            <div class="lg:hidden">
                <Button
                    id={menu.id}
                    class="size-11 p-0"
                    size="sm"
                    color="light"
                    aria-label={m.header_menu()}
                    aria-haspopup="dialog"
                    aria-expanded={menu.isOpen}
                    onclick={menu.toggle}
                >
                    <Icon name="menu" />
                </Button>

                <Dropdown
                    class="w-64 max-[22.5rem]:w-56 border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800"
                    placement="bottom-end"
                    role="dialog"
                    transitionParams={{ duration: 0 }}
                    aria-label={m.header_navigation()}
                    bind:isOpen={menu.isOpen}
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
                                class={menuItem}
                                href={managePath}
                                data-sveltekit-reload={tracker.hasStarted}
                                aria-current={isManagePage ? "page" : undefined}
                                onclick={closeMenu}
                            >
                                {m.header_manage()}
                            </DropdownItem>

                            <DropdownItem
                                class={menuItem}
                                href={helpPath}
                                aria-current={isHelpPage ? "page" : undefined}
                                onclick={closeMenu}
                            >
                                {m.help_title()}
                            </DropdownItem>

                            <DropdownItem
                                class={menuItem}
                                href={apiDocumentationUrl}
                                target="_blank"
                                rel="external noopener noreferrer"
                                onclick={closeMenu}
                            >
                                {m.header_api_documentation()}
                                <NewTabMark />
                            </DropdownItem>
                        </DropdownGroup>
                    </nav>
                </Dropdown>
            </div>

            <LocaleMenu />
            <ThemeToggle />
        </div>
    </div>
</header>
