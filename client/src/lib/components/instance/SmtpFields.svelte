<script lang="ts">
    /**
     * Fields of the mail server: its host and port, the account that sends the emails and receives the summaries and
     * the alerts of the administrator, and its password.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import SettingInput from "./SettingInput.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        hasPassword,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "smtp" ];
        errors: Record<string, string>;
        hasPassword: boolean;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
    <SettingInput
        label={m.settings_smtp_host()}
        bind:value={value.host}
        placeholder="smtp.example.com"
        mono
        error={findFieldError( errors, "smtp.host" )}
        {disabled}
    />

    <SettingInput
        label={m.settings_port()}
        type="number"
        bind:value={value.port}
        min={1}
        max={65535}
        mono
        error={findFieldError( errors, "smtp.port" )}
        {disabled}
    />
</div>

<div class="grid gap-4 sm:grid-cols-2">
    <SettingInput
        label={m.settings_smtp_username()}
        type="email"
        bind:value={value.username}
        help={m.settings_smtp_username_help()}
        error={findFieldError( errors, "smtp.username" )}
        {disabled}
    />

    <SecretInput
        label={m.common_password()}
        bind:value={value.password}
        isSet={hasPassword}
        help={m.settings_smtp_password_help()}
        error={findFieldError( errors, "smtp.password" )}
        {disabled}
    />
</div>
