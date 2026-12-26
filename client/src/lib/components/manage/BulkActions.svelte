<script lang="ts">
    /**
     * Actions on the items selected in a list, after their number: a button each or, on a phone, where they would take a
     * row each, one menu holding them all. A destructive action is written in red.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { Menu } from "#lib/utils/menu.svelte.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import type { IconName } from "#lib/config/icons.js";
    import Dropdown from "flowbite-svelte/Dropdown.svelte";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import DropdownItem from "flowbite-svelte/DropdownItem.svelte";
    import DropdownGroup from "flowbite-svelte/DropdownGroup.svelte";

    let { label, count, actions }: {
        label: string;
        count: string;
        actions: { label: string; icon: IconName; destructive?: boolean; run: () => void }[];
    } = $props();

    const menuId = $props.id();
    const menu = new Menu( menuId );
</script>

<div class="flex flex-wrap items-center gap-2 max-sm:w-full max-sm:justify-between sm:ms-auto" role="group" aria-label={label}>
    <span class="me-1 text-sm text-zinc-600 tabular-nums dark:text-zinc-400">{m.manage_bulk_selected( { count } )}</span>

    {#each actions as action ( action.label )}
        <Button
            class={[ "gap-1.5 max-sm:hidden", action.destructive && DANGER_BUTTON ]}
            size="xs"
            color="alternative"
            onclick={action.run}
        >
            <Icon name={action.icon} class="size-3.5" />
            {action.label}
        </Button>
    {/each}

    <div class="sm:hidden">
        <Button
            id={menu.id}
            class="min-h-11 gap-1.5"
            size="xs"
            color="alternative"
            aria-haspopup="dialog"
            aria-expanded={menu.isOpen}
            onclick={menu.toggle}
        >
            {m.manage_bulk_menu()}
            <Icon name="chevronDown" class="size-3.5" />
        </Button>

        <Dropdown
            class="w-60 border border-zinc-200 dark:border-zinc-700 dark:bg-zinc-800"
            placement="bottom-end"
            role="dialog"
            aria-label={label}
            bind:isOpen={menu.isOpen}
        >
            <DropdownGroup>
                {#each actions as action ( action.label )}
                    <DropdownItem
                        class={[
                            "flex min-h-11 w-full items-center gap-2 px-4 py-2.5 text-start dark:hover:bg-zinc-700",
                            action.destructive && DANGER_BUTTON
                        ]}
                        onclick={() =>
                        {
                            menu.isOpen = false;
                            action.run();
                        }}
                    >
                        <Icon name={action.icon} class="size-4" />
                        {action.label}
                    </DropdownItem>
                {/each}
            </DropdownGroup>
        </Dropdown>
    </div>
</div>
