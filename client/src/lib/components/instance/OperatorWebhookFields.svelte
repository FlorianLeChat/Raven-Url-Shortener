<script lang="ts">
    /**
     * Fields of the webhook of the operator: the service that receives the events, its address, the secret signing the
     * requests to the operator's own endpoint, since the services check no signature, and the events it receives, among
     * which the reports and the trust requests only the operator receives.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import SettingInput from "./SettingInput.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import { OPERATOR_EVENTS } from "#lib/config/settings.js";
    import { findWebhookService } from "#lib/config/webhooks.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import EventChoices from "#lib/components/options/EventChoices.svelte";
    import WebhookServiceSelect from "#lib/components/options/WebhookServiceSelect.svelte";

    let {
        value = $bindable(),
        errors,
        hasSecret,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "operatorWebhook" ];
        errors: Record<string, string>;
        hasSecret: boolean;
        disabled?: boolean;
    } = $props();

    const service = $derived( findWebhookService( value.format ) );
</script>

<div class="grid gap-4 sm:grid-cols-[12rem_minmax(0,1fr)]">
    <WebhookServiceSelect bind:value={value.format} {disabled} />

    <SettingInput
        label={m.settings_webhook_url()}
        type="url"
        bind:value={value.url}
        placeholder={service.placeholder}
        help={service.help()}
        mono
        error={findFieldError( errors, "operatorWebhook.url" )}
        {disabled}
    />
</div>

{#if value.format === "generic"}
    <SecretInput
        label={m.settings_webhook_secret()}
        bind:value={value.secret}
        isSet={hasSecret}
        help={m.settings_webhook_secret_help()}
        error={findFieldError( errors, "operatorWebhook.secret" )}
        {disabled}
    />
{/if}

<EventChoices bind:selected={value.events} events={OPERATOR_EVENTS} channel={m.settings_webhook()} {disabled} />
