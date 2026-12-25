<script lang="ts">
    /**
     * Lifetime of the management keys: how long one is valid, and how long its holder can still replace it once
     * expired.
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
        value: InstanceSettingsInput[ "managementKeys" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <NumberSetting
        label={m.settings_keys_validity()}
        help={m.settings_keys_validity_help()}
        bind:value={value.validityMonths}
        range={SETTING_RANGES.keyValidityMonths}
        {errors}
        path="managementKeys.validityMonths"
        {disabled}
    />

    <NumberSetting
        label={m.settings_keys_grace()}
        help={m.settings_keys_grace_help()}
        bind:value={value.graceDays}
        range={SETTING_RANGES.keyGraceDays}
        {errors}
        path="managementKeys.graceDays"
        {disabled}
    />
</div>
