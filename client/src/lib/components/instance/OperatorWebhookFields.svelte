<script lang="ts">
    /**
     * Fields of the webhook of the operator: its address, the secret signing its requests, and the events it receives,
     * among which the reports and the trust requests only the operator receives.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import SettingInput from "./SettingInput.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import { OPERATOR_EVENTS } from "#lib/config/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import EventChoices from "#lib/components/options/EventChoices.svelte";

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
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <SettingInput
        label={m.settings_webhook_url()}
        type="url"
        bind:value={value.url}
        placeholder="https://"
        mono
        error={findFieldError( errors, "operatorWebhook.url" )}
        {disabled}
    />

    <SecretInput
        label={m.settings_webhook_secret()}
        bind:value={value.secret}
        isSet={hasSecret}
        help={m.settings_webhook_secret_help()}
        error={findFieldError( errors, "operatorWebhook.secret" )}
        {disabled}
    />
</div>

<EventChoices bind:selected={value.events} events={OPERATOR_EVENTS} {disabled} />
