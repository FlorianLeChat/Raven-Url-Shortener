<script lang="ts">
    /**
     * Fields of the AI assistants: whether they only read, the links they create without the anti-robot check, with their
     * number a day once allowed, then how many tools they may call, folded since the list is long (see ToolChoices). In
     * read-only mode, the tools that write are locked with their ticks, as on the server, while the links without a check
     * are unticked and locked, since no link can be created. An amber line says when no tool is left open.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import ToolChoices from "./ToolChoices.svelte";
    import FoldedValues from "./FoldedValues.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import NumberSetting from "./NumberSetting.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import type { McpSettings } from "#lib/api/types.js";
    import SettingCheckbox from "./SettingCheckbox.svelte";
    import { HELPER_TONE, SETTING_RANGES, ASSISTANT_TOOLS, findClosedTools } from "#lib/config/settings.js";

    let {
        value = $bindable(),
        errors,
        isSearched = false,
        disabled = false
    }: {
        value: McpSettings;
        errors: Record<string, string>;
        isSearched?: boolean;
        disabled?: boolean;
    } = $props();

    const openCount = $derived( ASSISTANT_TOOLS.length - findClosedTools( { ...value, enabled: true } ).length );

    /**
     * Turns the read-only mode on or off. Turning it on also unticks the links without a check, which it rules out.
     *
     * @param isReadOnly Whether the assistants only read.
     * @author Claude
     */
    const setReadOnly = ( isReadOnly: boolean ): void =>
    {
        value.readOnly = isReadOnly;

        if ( isReadOnly ) value.captchaFree = false;
    };
</script>

<SettingCheckbox
    label={m.settings_mcp_read_only()}
    help={m.settings_mcp_read_only_help()}
    bind:checked={() => value.readOnly, setReadOnly}
    {disabled}
/>

<SettingCheckbox
    label={m.settings_mcp_captcha_free()}
    help={m.settings_mcp_captcha_free_help()}
    bind:checked={() => value.captchaFree && !value.readOnly, ( isFree ) => ( value.captchaFree = isFree )}
    disabled={disabled || value.readOnly}
/>

{#if value.captchaFree && !value.readOnly}
    <div class="sm:max-w-80">
        <NumberSetting
            label={m.settings_mcp_daily_links()}
            help={m.settings_mcp_daily_links_help()}
            bind:value={value.dailyLinks}
            range={SETTING_RANGES.quota}
            {errors}
            path="mcp.dailyLinks"
            {disabled}
        />
    </div>
{/if}

<div class="grid gap-2">
    <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50">
        {m.settings_mcp_tools_open( { count: formatNumber( openCount ), total: formatNumber( ASSISTANT_TOOLS.length ) } )}
    </P>

    <div class="empty:absolute" role="status">
        {#if openCount === 0}
            <P class={[ "flex max-w-reading items-start gap-1.5 text-xs", HELPER_TONE.warning ]}>
                <Icon name="alert" class="mt-0.5 size-3.5 shrink-0" />
                {m.settings_mcp_tools_none()}
            </P>
        {/if}
    </div>

    <FoldedValues
        title={m.settings_mcp()}
        labels={{ show: m.settings_mcp_tools_show(), hide: m.settings_mcp_tools_hide() }}
        isForced={isSearched}
    >
        <div class="grid gap-6 pt-2">
            <ToolChoices bind:tools={value.tools} readOnly={value.readOnly} {disabled} />
        </div>
    </FoldedValues>
</div>
