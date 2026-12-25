<script lang="ts">
    /**
     * Fields of the check of the target addresses: the HTTP codes that let an address pass, one or a range a line, and
     * the redirections the server follows.
     *
     * @author Claude
     */
    import LinesInput from "./LinesInput.svelte";
    import * as m from "#lib/locales/messages.js";
    import NumberSetting from "./NumberSetting.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import { SETTING_RANGES } from "#lib/config/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "targetCheck" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<LinesInput
    label={m.settings_target_check_statuses()}
    bind:value={value.acceptedStatuses}
    help={m.settings_target_check_statuses_help()}
    error={findFieldError( errors, "targetCheck.acceptedStatuses" )}
    placeholder="200-299"
    {disabled}
/>

<div class="sm:max-w-56">
    <NumberSetting
        label={m.settings_target_check_redirects()}
        help={m.settings_target_check_redirects_help()}
        bind:value={value.maxRedirects}
        range={SETTING_RANGES.redirects}
        {errors}
        path="targetCheck.maxRedirects"
        {disabled}
    />
</div>
