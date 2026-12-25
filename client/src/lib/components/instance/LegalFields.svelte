<script lang="ts">
    /**
     * Facts the legal documents of the site state about who runs it: the publisher, the contact address, the hosting
     * company, the country whose law applies and the city whose courts settle a dispute.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SettingInput from "./SettingInput.svelte";
    import CountrySelect from "./CountrySelect.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "legal" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <SettingInput
        label={m.settings_legal_publisher()}
        bind:value={value.publisher}
        help={m.settings_legal_publisher_help()}
        error={findFieldError( errors, "legal.publisher" )}
        {disabled}
    />

    <SettingInput
        label={m.settings_legal_contact()}
        type="email"
        bind:value={value.contact}
        help={m.settings_legal_contact_help()}
        mono
        error={findFieldError( errors, "legal.contact" )}
        {disabled}
    />

    <SettingInput
        label={m.settings_legal_host()}
        bind:value={value.host}
        help={m.settings_legal_host_help()}
        error={findFieldError( errors, "legal.host" )}
        {disabled}
    />

    <CountrySelect
        bind:value={value.country}
        error={findFieldError( errors, "legal.country" )}
        {disabled}
    />

    <SettingInput
        label={m.settings_legal_jurisdiction()}
        bind:value={value.jurisdiction}
        help={m.settings_legal_jurisdiction_help()}
        error={findFieldError( errors, "legal.jurisdiction" )}
        {disabled}
    />
</div>
