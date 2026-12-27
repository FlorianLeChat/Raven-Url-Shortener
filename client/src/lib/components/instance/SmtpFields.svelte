<script lang="ts">
    /**
     * Fields of the mail server: its host and port, how the connection is encrypted, the account that sends
     * the emails and receives the summaries of the administrator, and its password. A port that rarely goes with the
     * encryption chosen says so under its field.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import SettingInput from "./SettingInput.svelte";
    import NumberSetting from "./NumberSetting.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import { TLS_PORTS, SETTING_RANGES, SMTP_ENCRYPTIONS } from "#lib/config/settings.js";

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

    const encryptionName = $props.id();

    const portHint = $derived.by( () =>
    {
        const isTlsPort = Number( value.port ) === TLS_PORTS.smtp;

        if ( ( value.tls === "implicit" ) === isTlsPort )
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

    <NumberSetting
        label={m.settings_port()}
        help={portHint}
        bind:value={value.port}
        range={SETTING_RANGES.port}
        {errors}
        path="smtp.port"
        {disabled}
    />
</div>

<fieldset {disabled}>
    <legend class="mb-2 text-sm font-medium">{m.settings_smtp_tls()}</legend>

    <div class="grid gap-2">
        {#each SMTP_ENCRYPTIONS as encryption ( encryption.value )}
            <RadioCard
                name={encryptionName}
                value={encryption.value}
                title={encryption.title()}
                help={encryption.help()}
                bind:group={value.tls}
            />
        {/each}
    </div>
</fieldset>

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
        error={findFieldError( errors, "smtp.password" )}
        {disabled}
    />
</div>
