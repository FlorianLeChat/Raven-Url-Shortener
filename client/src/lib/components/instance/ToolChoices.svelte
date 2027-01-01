<script lang="ts">
    /**
     * Checkbox for each tool of the MCP server, those of the links apart from those of the administrator, which can be
     * left out, each list split into what reads, what changes something and what touches the keys. A button ticks a whole
     * group, or unticks it once it is full. In read-only mode, the groups that write keep their ticks but are locked. The
     * tools the settings close (`closedTools`) say so beside their name, or once beside the title of a group they fill. The tools ticked keep the order of the lists, so ticking one back leaves nothing to save.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { QUIET_BUTTON } from "#lib/config/buttons.js";
    import type { AssistantTool } from "#lib/api/types.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { sortTools, LINK_TOOLS, ADMIN_TOOLS, HELPER_TONE, TOOL_GROUPS } from "#lib/config/settings.js";

    let {
        tools = $bindable(),
        closedTools = [],
        hasAdminTools = true,
        readOnly = false,
        disabled = false
    }: {
        tools: AssistantTool[];
        closedTools?: AssistantTool[];
        hasAdminTools?: boolean;
        readOnly?: boolean;
        disabled?: boolean;
    } = $props();

    const groupId = $props.id();

    const linkGroup = {
        id: `${ groupId }-links`,
        legend: m.settings_mcp_link_tools,
        help: m.settings_mcp_link_tools_help,
        choices: LINK_TOOLS
    };
    const adminGroup = {
        id: `${ groupId }-admin`,
        legend: m.settings_mcp_admin_tools,
        help: m.settings_mcp_admin_tools_help,
        choices: ADMIN_TOOLS
    };

    const lists = $derived( ( hasAdminTools ? [ linkGroup, adminGroup ] : [ linkGroup ] ).map( ( list ) => ( {
        ...list,
        groups: TOOL_GROUPS.map( ( { value, label } ) =>
        {
            const choices = list.choices.filter( ( { group } ) => group === value );

            return {
                label,
                choices,
                id: `${ list.id }-${ value }`,
                isLocked: disabled || ( readOnly && value !== "read" ),
                isClosed: choices.every( ( choice ) => closedTools.includes( choice.value ) ),
                isFull: choices.every( ( choice ) => tools.includes( choice.value ) )
            };
        } )
    } ) ) );

    /**
     * Opens or closes tools.
     *
     * @param names Names of the tools.
     * @param isOpen Whether an assistant may call them.
     * @author Claude
     */
    const toggle = ( names: AssistantTool[], isOpen: boolean ): void =>
    {
        const others = tools.filter( ( tool ) => !names.includes( tool ) );

        tools = sortTools( isOpen ? [ ...others, ...names ] : others );
    };
</script>

{#each lists as list ( list.id )}
    <fieldset {disabled} aria-describedby={list.id}>
        <legend class="text-sm font-medium">{list.legend()}</legend>

        <Helper class={[ "mt-0.5 max-w-reading", HELPER_TONE.help ]} id={list.id}>{list.help()}</Helper>

        {#each list.groups as group ( group.id )}
            <fieldset class="mt-3" disabled={group.isLocked} aria-labelledby={group.id}>
                <div class="flex min-h-8 items-center justify-between gap-x-4 border-b border-zinc-200 dark:border-zinc-700">
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400" id={group.id}>
                        {group.label()}

                        {#if group.isClosed}
                            <span class="font-normal">({m.keys_tools_closed_group()})</span>
                        {/if}
                    </span>

                    {#if !group.isLocked}
                        {const label = $derived(
                            group.isFull ? m.settings_mcp_untick_all() : m.settings_mcp_tick_all()
                        );}
                        <Button
                            class={[ "min-h-11 shrink-0 sm:min-h-8", QUIET_BUTTON ]}
                            size="xs"
                            color="alternative"
                            aria-label={m.common_named_action( { action: label, name: `${ list.legend() }, ${ group.label() }` } )}
                            onclick={() => toggle( group.choices.map( ( { value } ) => value ), !group.isFull )}
                        >
                            {label}
                        </Button>
                    {/if}
                </div>

                <div class="mt-1 grid gap-x-4 sm:grid-cols-2">
                    {#each group.choices as tool ( tool.value )}
                        <Checkbox
                            class="mt-0.5 shrink-0"
                            classes={{ div: "items-start py-3 font-normal sm:py-1.5" }}
                            bind:checked={() => tools.includes( tool.value ), ( isOpen ) => toggle( [ tool.value ], isOpen )}
                            disabled={group.isLocked}
                        >
                            <span>
                                {tool.label()}

                                {#if !group.isClosed && closedTools.includes( tool.value )}
                                    <span class="text-xs text-zinc-600 dark:text-zinc-400">({m.keys_tools_closed()})</span>
                                {/if}
                            </span>
                        </Checkbox>
                    {/each}
                </div>
            </fieldset>
        {/each}
    </fieldset>
{/each}
