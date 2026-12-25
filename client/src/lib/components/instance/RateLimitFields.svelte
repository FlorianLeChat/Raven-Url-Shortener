<script lang="ts">
    /**
     * Fields of the rate limits of the API: the read and the write requests a minute of each address. The limits of
     * the destinations and of the passwords of the links apply whether these are on or not, so they have their own rows
     * (see `SettingsForm`).
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SettingInput from "./SettingInput.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import { RATE_LIMIT_MAX } from "#lib/config/settings.js";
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
    <SettingInput
        label={m.settings_rate_limits_read()}
        type="number"
        bind:value={value.readApi}
        min={1}
        max={RATE_LIMIT_MAX}
        mono
        error={findFieldError( errors, "rateLimits.readApi" )}
        {disabled}
    />

    <SettingInput
        label={m.settings_rate_limits_write()}
        type="number"
        bind:value={value.writeApi}
        min={1}
        max={RATE_LIMIT_MAX}
        mono
        error={findFieldError( errors, "rateLimits.writeApi" )}
        {disabled}
    />
</div>
