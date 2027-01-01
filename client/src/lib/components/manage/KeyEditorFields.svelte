<script lang="ts">
    /**
     * Fields shared by the creation and the change of an access key: one checkbox per capability with what it lets
     * the holder do, then the expiration day, empty when the key never expires, and the tools an AI assistant connected
     * with the key is limited to, if any. Given the settings of the assistants (`mcp`), the tools they close are
     * marked, and an amber line counts those ticked, which the key does not open. A limit without a tool, which the API would read as no
     * limit, is refused before the form is sent (`refusesTools`). The administrator capability covers all the others, so it stands apart, and once ticked the others show as
     * granted and cannot be changed. The browser draws the date field in its own language, so the chosen day is also
     * spelled out under it in the language of the site.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import type { McpSettings } from "#lib/api/types.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import type { AccessKeyInput } from "#lib/api/manage.js";
    import { formatDay, formatNumber } from "#lib/utils/format.js";
    import ToolChoices from "#lib/components/instance/ToolChoices.svelte";
    import { CAPABILITIES, ADMIN_CAPABILITY } from "#lib/config/capabilities.js";
    import SettingCheckbox from "#lib/components/instance/SettingCheckbox.svelte";
    import { LINK_TOOLS, ADMIN_TOOLS, HELPER_TONE, findClosedTools } from "#lib/config/settings.js";

    let { input = $bindable(), mcp = null, disabled }: { input: AccessKeyInput; mcp?: McpSettings | null; disabled: boolean } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;
    const assistantId = `${ fieldId }-assistant`;

    let assistant = $state<HTMLElement | null>( null );
    let hasTried = $state( false );

    const isAdmin = $derived( input.capabilities.includes( ADMIN_CAPABILITY ) );
    const isMissingTool = $derived( input.assistantTools?.length === 0 );
    const holdsAdminTool = $derived( ADMIN_TOOLS.some( ( { value } ) => input.assistantTools?.includes( value ) ) );
    const closedTools = $derived( mcp === null ? [] : findClosedTools( mcp ) );
    const closedCount = $derived( ( input.assistantTools ?? [] ).filter( ( tool ) => closedTools.includes( tool ) ).length );
    const reading = $derived( input.expiresAt === "" ? m.keys_expiration_never() : formatDay( input.expiresAt ) );

    /**
     * Limits the key to the tools of the links, for the administrator to untick some, or lifts the limit.
     *
     * @param isLimited Whether the key opens some tools only.
     * @author Claude
     */
    const limitTools = ( isLimited: boolean ): void =>
    {
        hasTried = false;
        input.assistantTools = isLimited ? LINK_TOOLS.map( ( { value } ) => value ) : null;
    };

    /**
     * Refuses a limit that holds no tool: the box of the limit says so and takes the focus. Call it before the form is sent.
     *
     * @returns Whether a tool has to be ticked first.
     * @author Claude
     */
    export const refusesTools = (): boolean =>
    {
        hasTried = isMissingTool;

        if ( isMissingTool )
        {
            assistant?.querySelector( "input" )?.focus();
        }

        return isMissingTool;
    };

    /**
     * Grants or withdraws a capability.
     *
     * @param value Name of the capability.
     * @param granted Whether the key holds it from now on.
     * @author Claude
     */
    const toggle = ( value: string, granted: boolean ): void =>
    {
        const others = input.capabilities.filter( ( capability ) => capability !== value );

        input.capabilities = granted ? [ ...others, value ] : others;
    };
</script>

<fieldset class="grid gap-2.5" {disabled}>
    <legend class="mb-2 text-sm font-medium text-zinc-950 dark:text-zinc-50">{m.keys_capabilities()}</legend>

    {#each CAPABILITIES as capability ( capability.value )}
        {const isAdminBox = $derived( capability.value === ADMIN_CAPABILITY );}
        {const describedBy = $derived( `${ fieldId }-${ capability.value }` );}
        <div class={isAdminBox ? "mb-1 border-b border-zinc-200 pb-3.5 dark:border-zinc-800" : undefined}>
            <Checkbox
                class="mt-0.5 shrink-0"
                classes={{ div: "items-start font-medium text-zinc-950 max-sm:py-3 dark:text-zinc-50" }}
                checked={isAdmin || input.capabilities.includes( capability.value )}
                disabled={disabled || ( isAdmin && !isAdminBox )}
                onchange={( change: Event ) => toggle( capability.value, ( change.currentTarget as HTMLInputElement ).checked )}
                aria-describedby={describedBy}
            >
                {capability.label()}
            </Checkbox>

            <Helper class={[ "ps-6 max-sm:-mt-2.5 sm:mt-1", HELPER_TONE.help ]} id={describedBy}>{capability.description()}</Helper>
        </div>
    {/each}
</fieldset>

<div class="grid max-w-xs gap-1.5">
    <Label for={fieldId}>{m.keys_expiration()}</Label>

    <Input id={fieldId} type="date" bind:value={input.expiresAt} {disabled} aria-describedby={helpId} />

    <Helper class="text-zinc-600 dark:text-zinc-400" id={helpId}>{reading}</Helper>
</div>

<div
    class="grid gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-800"
    role="group"
    aria-labelledby={assistantId}
    bind:this={assistant}
>
    <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50" id={assistantId}>{m.keys_assistant()}</P>

    <SettingCheckbox
        label={m.keys_tools_limit()}
        help={m.keys_tools_limit_help()}
        error={hasTried && isMissingTool ? m.keys_tools_missing() : undefined}
        bind:checked={() => input.assistantTools !== null, limitTools}
        {disabled}
    />

    <div class="empty:absolute" role="status">
        {#if closedCount > 0}
            <P class={[ "flex max-w-reading items-start gap-1.5 text-xs", HELPER_TONE.warning ]}>
                <Icon name="alert" class="mt-0.5 size-3.5 shrink-0" />
                {m.keys_tools_closed_count( { count: formatNumber( closedCount ) } )}
            </P>
        {/if}
    </div>

    {#if input.assistantTools !== null}
        <div class="ms-2 grid gap-4 border-s border-zinc-200 ps-4 dark:border-zinc-700">
            <ToolChoices bind:tools={input.assistantTools} {closedTools} hasAdminTools={isAdmin || holdsAdminTool} {disabled} />
        </div>
    {/if}
</div>
