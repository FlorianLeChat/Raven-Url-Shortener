<script lang="ts">
    /**
     * Fields of the rate limits of the API: the read and the write requests a minute of each address. The limits of
     * the destinations and of the passwords of the links apply whether these are on or not, so they have their own rows
     * (see `SettingsForm`).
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
        value: InstanceSettingsInput[ "rateLimits" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <NumberSetting
        label={m.settings_rate_limits_read()}
        bind:value={value.readApi}
        range={SETTING_RANGES.rateLimit}
        {errors}
        path="rateLimits.readApi"
        {disabled}
    />

    <NumberSetting
        label={m.settings_rate_limits_write()}
        bind:value={value.writeApi}
        range={SETTING_RANGES.rateLimit}
        {errors}
        path="rateLimits.writeApi"
        {disabled}
    />
</div>
