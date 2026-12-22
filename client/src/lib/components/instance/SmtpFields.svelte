<script lang="ts">
    /**
     * Fields of the mail server: its host and port, whether it expects implicit TLS rather than STARTTLS, the account
     * that sends the emails and receives the summaries and the alerts of the administrator, and its password. A port that
     * rarely goes with the encryption chosen says so under its field.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import SettingInput from "./SettingInput.svelte";
    import { TLS_PORTS } from "#lib/config/settings.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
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

    const portHint = $derived.by( () =>
    {
        const isTlsPort = Number( value.port ) === TLS_PORTS.smtp;

        if ( value.implicitTls === isTlsPort )
        {
            return undefined;
        }

        return isTlsPort ? m.settings_port_mail() : m.settings_port_implicit();
    } );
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
        help={portHint}
        mono
        error={findFieldError( errors, "smtp.port" )}
        {disabled}
    />
</div>

<Checkbox class="shrink-0" classes={{ div: "font-normal" }} bind:checked={value.implicitTls} {disabled}>
    {m.settings_smtp_implicit_tls()}
</Checkbox>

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
