<script lang="ts">
    /**
     * Fields of the private API: the browser origins allowed to call it, one a line (`*` for any), and the private API
     * key the requests send.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import LinesInput from "./LinesInput.svelte";
    import SecretInput from "./SecretInput.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        hasKey,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "privateApi" ];
        errors: Record<string, string>;
        hasKey: boolean;
        disabled?: boolean;
    } = $props();
</script>

<LinesInput
    label={m.settings_private_api_origins()}
    bind:value={value.allowedOrigins}
    placeholder="https://url.example.org"
    help={m.settings_private_api_origins_help()}
    error={findFieldError( errors, "privateApi.allowedOrigins" )}
    {disabled}
/>

<SecretInput
    label={m.settings_private_api_key()}
    bind:value={value.key}
    isSet={hasKey}
    help={m.settings_private_api_key_help()}
    error={findFieldError( errors, "privateApi.key" )}
    {disabled}
/>
