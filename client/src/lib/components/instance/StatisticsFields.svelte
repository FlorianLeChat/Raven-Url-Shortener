<script lang="ts">
    /**
     * What the visit statistics keep: the days the visits stay, and the sites a link counts apart each day.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import NumberSetting from "./NumberSetting.svelte";
    import { SETTING_RANGES } from "#lib/config/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "statistics" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <NumberSetting
        label={m.settings_statistics_retention()}
        help={m.settings_statistics_retention_help()}
        bind:value={value.retentionDays}
        range={SETTING_RANGES.retentionDays}
        {errors}
        path="statistics.retentionDays"
        {disabled}
    />

    <NumberSetting
        label={m.settings_statistics_referrers()}
        help={m.settings_statistics_referrers_help()}
        bind:value={value.referrerHosts}
        range={SETTING_RANGES.referrerHosts}
        {errors}
        path="statistics.referrerHosts"
        {disabled}
    />
</div>
