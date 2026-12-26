<script lang="ts">
    /**
     * Share menu of a created link: a button opening a Flowbite dropdown of the networks, then email and, when
     * the browser offers one, the share sheet of the operating system, which is only known once mounted since the
     * prerendered page cannot tell. Each network is a plain link to its own share page in a new tab, so nothing is
     * loaded from it or sent to it before the reader picks it, and only the short link is shared, never its target. The
     * email opens apart too: followed in place, it would count as leaving the page and ask about the keys not saved.
     * The dropdown is a labelled dialog, as the menu of the header, since it holds links and a button rather than
     * menu items.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import { Menu } from "#lib/utils/menu.svelte.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Dropdown from "flowbite-svelte/Dropdown.svelte";
    import BrandIcon from "#lib/components/ui/BrandIcon.svelte";
    import DropdownItem from "flowbite-svelte/DropdownItem.svelte";
    import DropdownGroup from "flowbite-svelte/DropdownGroup.svelte";
    import { SHARE_TARGETS, emailShareUrl } from "#lib/config/share.js";
    import { canShareNatively, shareNatively } from "#lib/utils/browser.js";

    let { url, slug }: { url: string; slug: string } = $props();

    const menuId = $props.id();
    const menu = new Menu( menuId );

    let hasSystemShare = $state( false );

    const item = "flex items-center gap-2.5 px-4 py-2 max-sm:py-3 dark:hover:bg-zinc-700";
    const mark = "size-4 text-zinc-700 dark:text-zinc-300";

    onMount( () =>
    {
        hasSystemShare = canShareNatively( url );
    } );

    /**
     * Closes the menu once a link of it is followed, since the page stays open behind the new tab.
     *
     * @author Claude
     */
    const close = (): void =>
    {
        menu.isOpen = false;
    };

    /**
     * Closes the menu and hands the short link to the share sheet of the operating system.
     *
     * @author Claude
     */
    const shareWithSystem = async (): Promise<void> =>
    {
        menu.isOpen = false;

        await shareNatively( url );
    };
</script>

<Button
    id={menu.id}
    class="min-h-11 gap-1.5 sm:min-h-0"
    size="xs"
    color="alternative"
    aria-haspopup="dialog"
    aria-expanded={menu.isOpen}
    onclick={menu.toggle}
    aria-label={m.results_share_menu( { slug } )}
>
    <Icon name="share" class="size-3.5" />
    {m.results_share()}
</Button>

<Dropdown
    class="w-52 border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800"
    placement="bottom-end"
    role="dialog"
    aria-label={m.results_share_menu( { slug } )}
    bind:isOpen={menu.isOpen}
>
    <DropdownGroup>
        {#each SHARE_TARGETS as target ( target.brand )}
            <DropdownItem
                class={item}
                href={target.href( url )}
                target="_blank"
                rel="external noopener noreferrer"
                onclick={close}
            >
                <BrandIcon name={target.brand} class={mark} />
                {target.name}
            </DropdownItem>
        {/each}
    </DropdownGroup>

    <DropdownGroup>
        <DropdownItem class={item} href={emailShareUrl( url )} target="_blank" rel="noopener" onclick={close}>
            <Icon name="mail" class={mark} />
            {m.results_share_email()}
        </DropdownItem>

        {#if hasSystemShare}
            <DropdownItem class={item} onclick={shareWithSystem}>
                <Icon name="more" class={mark} />
                {m.results_share_system()}
            </DropdownItem>
        {/if}
    </DropdownGroup>
</Dropdown>
