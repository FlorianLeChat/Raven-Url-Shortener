<script lang="ts">
    /**
     * Fields of the MQTT broker of the operator: its host, port and account, TLS and the certificate authority checking
     * it, the prefix of the topics, the quality of service and the retain flag of the messages, and the events it
     * receives. The quality of service is a choice of three cards.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import SettingInput from "./SettingInput.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { TLS_PORTS } from "#lib/config/settings.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import { OPERATOR_EVENTS } from "#lib/config/settings.js";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import EventChoices from "#lib/components/options/EventChoices.svelte";

    let {
        value = $bindable(),
        errors,
        hasPassword,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "operatorMqtt" ];
        errors: Record<string, string>;
        hasPassword: boolean;
        disabled?: boolean;
    } = $props();

    const qosName = $props.id();

    const portHint = $derived.by( () =>
    {
        const isTlsPort = Number( value.port ) === TLS_PORTS.mqtt;

        if ( value.tls === isTlsPort )
        {
            return undefined;
        }

        return isTlsPort ? m.settings_port_plain() : m.settings_port_tls();
    } );

    const QOS_LEVELS = [
        { value: 0, title: m.settings_mqtt_qos_0, help: m.settings_mqtt_qos_0_help },
        { value: 1, title: m.settings_mqtt_qos_1, help: m.settings_mqtt_qos_1_help },
        { value: 2, title: m.settings_mqtt_qos_2, help: m.settings_mqtt_qos_2_help }
    ];

    const qosErrorId = `${ qosName }-error`;
    const qosError = $derived( findFieldError( errors, "operatorMqtt.qos" ) );
</script>

<div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
    <SettingInput
        label={m.settings_mqtt_host()}
        bind:value={value.host}
        placeholder="broker.example.com"
        mono
        error={findFieldError( errors, "operatorMqtt.host" )}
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
        error={findFieldError( errors, "operatorMqtt.port" )}
        {disabled}
    />
</div>

<div class="grid gap-4 sm:grid-cols-2">
    <SettingInput
        label={m.options_mqtt_username()}
        bind:value={value.username}
        error={findFieldError( errors, "operatorMqtt.username" )}
        {disabled}
    />

    <SecretInput
        label={m.common_password()}
        bind:value={value.password}
        isSet={hasPassword}
        help={m.settings_mqtt_password_help()}
        error={findFieldError( errors, "operatorMqtt.password" )}
        {disabled}
    />
</div>

<div class="grid gap-4 sm:grid-cols-2">
    <SettingInput
        label={m.settings_mqtt_prefix()}
        bind:value={value.topicPrefix}
        help={m.settings_mqtt_prefix_help()}
        mono
        error={findFieldError( errors, "operatorMqtt.topicPrefix" )}
        {disabled}
    />

    <SettingInput
        label={m.settings_mqtt_ca_file()}
        bind:value={value.tlsCaFile}
        placeholder="/etc/ssl/certs/ca.pem"
        help={m.settings_mqtt_ca_file_help()}
        mono
        error={findFieldError( errors, "operatorMqtt.tlsCaFile" )}
        disabled={disabled || !value.tls}
    />
</div>

<div class="grid gap-2.5">
    <Checkbox
        class="shrink-0"
        classes={{ div: "font-normal" }}
        bind:checked={value.tls}
        {disabled}
    >
        {m.settings_mqtt_tls()}
    </Checkbox>

    <Checkbox class="shrink-0" classes={{ div: "font-normal" }} bind:checked={value.retain} {disabled}>
        {m.settings_mqtt_retain()}
    </Checkbox>
</div>

<fieldset {disabled} aria-describedby={qosError ? qosErrorId : undefined}>
    <legend class="mb-2 text-sm font-medium">{m.settings_mqtt_qos()}</legend>

    <div class="grid gap-2 sm:grid-cols-3">
        {#each QOS_LEVELS as level ( level.value )}
            <RadioCard
                bind:group={value.qos}
                name={qosName}
                value={level.value}
                title={level.title()}
                help={level.help()}
            />
        {/each}
    </div>

    {#if qosError}
        <Helper class="mt-1.5 text-red-700 dark:text-red-400" id={qosErrorId}>{qosError}</Helper>
    {/if}
</fieldset>

<EventChoices bind:selected={value.events} events={OPERATOR_EVENTS} {disabled} />
