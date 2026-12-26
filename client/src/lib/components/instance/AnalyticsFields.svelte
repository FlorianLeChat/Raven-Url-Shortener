<script lang="ts">
    /**
     * Fields of the Umami analytics the website loads: the address of the Umami instance, the identifier of the site,
     * the name of the environment sent with each event, and whether a visitor sending Do Not Track or Global Privacy
     * Control is left untracked, which the GDPR locks.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SettingInput from "./SettingInput.svelte";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        isGdpr,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "analytics" ];
        errors: Record<string, string>;
        isGdpr: boolean;
        disabled?: boolean;
    } = $props();
</script>

<SettingInput
    label={m.settings_analytics_endpoint()}
    type="url"
    bind:value={value.endpoint}
    placeholder="https://"
    mono
    error={findFieldError( errors, "analytics.endpoint" )}
    {disabled}
/>

<div class="grid gap-4 sm:grid-cols-2">
    <SettingInput
        label={m.settings_analytics_project()}
        bind:value={value.projectId}
        mono
        error={findFieldError( errors, "analytics.projectId" )}
        {disabled}
    />

    <SettingInput
        label={m.settings_analytics_environment()}
        bind:value={value.environment}
        placeholder="production"
        mono
        error={findFieldError( errors, "analytics.environment" )}
        {disabled}
    />
</div>

<Checkbox class="shrink-0" classes={{ div: "font-normal" }} bind:checked={value.respectDnt} disabled={disabled || isGdpr}>
    {m.settings_analytics_dnt()}
</Checkbox>
