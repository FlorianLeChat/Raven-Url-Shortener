<script lang="ts">
    /**
     * Menu of quick actions on one link of the administrator's search: copy the short link, open the target address
     * in a new tab when it is an `http:` or `https:` address, disable or enable the link, delete it. The menu closes as
     * soon as an action is chosen; the row runs the action and tells its outcome.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import { isHttpUrl } from "#lib/utils/url.js";
    import { Menu } from "#lib/utils/menu.svelte.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import Dropdown from "flowbite-svelte/Dropdown.svelte";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import DropdownItem from "flowbite-svelte/DropdownItem.svelte";
    import DropdownGroup from "flowbite-svelte/DropdownGroup.svelte";

    let {
        link,
        disabled,
        running,
        oncopy,
        ontoggle,
        ondelete
    }: {
        link: Link;
        disabled: boolean;
        running: boolean;
        oncopy: () => void;
        ontoggle: () => void;
        ondelete: () => void;
    } = $props();

    const ITEM_CLASS = "flex w-full items-center gap-2 px-4 py-2.5 text-start dark:hover:bg-zinc-700";

    const canOpenTarget = $derived( isHttpUrl( link.url ) );

    const menuId = $props.id();
    const menu = new Menu( menuId );

    /**
     * Closes the menu, then runs the action chosen.
     *
     * @param action Action of the item.
     * @author Claude
     */
    const choose = ( action: () => void ) => (): void =>
    {
        menu.isOpen = false;
        action();
    };
</script>

<div>
    <Button
        id={menu.id}
        class="size-11 p-0 sm:size-8.5"
        size="xs"
        color="alternative"
        disabled={disabled || running}
        aria-label={m.manage_row_actions( { slug: link.slug } )}
        aria-haspopup="dialog"
        aria-expanded={menu.isOpen}
        onclick={menu.toggle}
    >
        {#if running}
            <Spinner size="4" color="gray" />
        {:else}
            <Icon name="more" class="size-5" />
        {/if}
    </Button>

    <Dropdown
        class="w-68 border border-zinc-200 dark:border-zinc-700 dark:bg-zinc-800"
        placement="bottom-end"
        role="dialog"
        aria-label={m.manage_row_actions( { slug: link.slug } )}
        bind:isOpen={menu.isOpen}
    >
        <DropdownGroup>
            <DropdownItem class={ITEM_CLASS} onclick={choose( oncopy )}>
                <Icon name="copy" class="size-4" />
                {m.manage_row_copy()}
            </DropdownItem>

            {#if canOpenTarget}
                <DropdownItem
                    class={ITEM_CLASS}
                    href={link.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    onclick={() => ( menu.isOpen = false )}
                >
                    <Icon name="globe" class="size-4" />
                    {m.manage_row_open_target()}
                    <NewTabMark />
                </DropdownItem>
            {/if}

            <DropdownItem class={ITEM_CLASS} onclick={choose( ontoggle )}>
                <Icon name={link.enabled ? "lock" : "check"} class="size-4" />
                {link.enabled ? m.manage_action_disable() : m.manage_action_enable()}
            </DropdownItem>

            <DropdownItem class={`${ ITEM_CLASS } ${ DANGER_BUTTON }`} onclick={choose( ondelete )}>
                <Icon name="trash" class="size-4" />
                {m.manage_action_delete()}
            </DropdownItem>
        </DropdownGroup>
    </Dropdown>
</div>
