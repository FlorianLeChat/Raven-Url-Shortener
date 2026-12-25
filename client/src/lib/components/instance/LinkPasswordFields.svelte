<script lang="ts">
    /**
     * Limits of the passwords tried on the protected links: those checked for a visitor in a minute, then the wrong ones
     * in 15 minutes, from a visitor and from everyone.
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
        label={m.settings_passwords_failures()}
        help={m.settings_passwords_failures_help()}
        bind:value={value.passwordFailures}
        range={SETTING_RANGES.passwords}
        {errors}
        path="rateLimits.passwordFailures"
        {disabled}
    />

    <NumberSetting
        label={m.settings_passwords_link()}
        help={m.settings_passwords_link_help()}
        bind:value={value.linkPasswordFailures}
        range={SETTING_RANGES.linkPasswords}
        {errors}
        path="rateLimits.linkPasswordFailures"
        {disabled}
    />

    <NumberSetting
        label={m.settings_passwords_checks()}
        help={m.settings_passwords_checks_help()}
        bind:value={value.passwordChecks}
        range={SETTING_RANGES.passwords}
        {errors}
        path="rateLimits.passwordChecks"
        {disabled}
    />
</div>
