<script lang="ts">
    /**
     * Language menu of the header: a globe button naming the language the page is written in, which opens a Flowbite
     * dropdown listing every language in its own words, each marked with its `lang` so a screen reader pronounces it
     * right, and the current one checked. Below `lg` the button keeps the globe alone, a 44px touch target, and its
     * accessible name still starts with the visible text where there is one (WCAG 2.5.3). Choosing a language rewrites
     * the page in place, through the language state, so nothing the reader typed is lost. The menu opens without the
     * fade of Flowbite: in the sticky header, after the crossfade of a theme switch, it crashes the page in WebKit.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { Menu } from "#lib/utils/menu.svelte.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { locale } from "#lib/state/locale.svelte.js";
    import type { Locale } from "#lib/locales/runtime.js";
    import Dropdown from "flowbite-svelte/Dropdown.svelte";
    import DropdownItem from "flowbite-svelte/DropdownItem.svelte";
    import DropdownGroup from "flowbite-svelte/DropdownGroup.svelte";

    const LANGUAGES: { code: Locale; name: () => string }[] = [
        { code: "en", name: m.header_locale_english },
        { code: "fr", name: m.header_locale_french }
    ];

    const currentName = $derived( LANGUAGES.find( ( language ) => language.code === locale.current )?.name() ?? "" );

    const menuId = $props.id();
    const menu = new Menu( menuId );

    /**
     * Writes the page in the chosen language and closes the menu.
     *
     * @param code Language chosen.
     * @author Claude
     */
    const choose = ( code: Locale ): void =>
    {
        menu.isOpen = false;

        if ( code !== locale.current )
        {
            locale.change( code );
        }
    };
</script>

<div>
    <Button
        id={menu.id}
        class="h-11 min-w-11 gap-1.5 px-0 lg:h-9 lg:px-2.5"
        size="sm"
        color="light"
        aria-label={m.header_locale_label( { language: currentName } )}
        aria-haspopup="dialog"
        aria-expanded={menu.isOpen}
        onclick={menu.toggle}
    >
        <Icon name="globe" />
        <span class="hidden lg:inline">{currentName}</span>
        <Icon name="chevronDown" class="hidden size-3.5 lg:block" />
    </Button>

    <Dropdown
        class="w-44 border border-zinc-200 dark:border-zinc-700 dark:bg-zinc-800"
        placement="bottom-end"
        role="dialog"
        transitionParams={{ duration: 0 }}
        aria-label={m.header_locale_menu()}
        bind:isOpen={menu.isOpen}
    >
        <DropdownGroup>
            {#each LANGUAGES as language ( language.code )}
                {const isCurrent = $derived( language.code === locale.current );}
                <DropdownItem
                    class="flex min-h-11 w-full items-center justify-between gap-3 px-4 py-2.5 text-start aria-[current=true]:font-medium dark:hover:bg-zinc-700"
                    lang={language.code}
                    aria-current={isCurrent ? "true" : undefined}
                    onclick={() => choose( language.code )}
                >
                    {language.name()}

                    {#if isCurrent}
                        <Icon name="check" class="size-4 text-primary-700 dark:text-primary-400" />
                    {/if}
                </DropdownItem>
            {/each}
        </DropdownGroup>
    </Dropdown>
</div>
