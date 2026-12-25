<script lang="ts">
    /**
     * Rules of the custom slugs: their lengths, which share a row, and whether a link may take a slug another one gave
     * up.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import NumberSetting from "./NumberSetting.svelte";
    import SettingCheckbox from "./SettingCheckbox.svelte";
    import { SETTING_RANGES } from "#lib/config/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "customSlugs" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <NumberSetting
        label={m.settings_custom_slugs_min()}
        bind:value={value.minLength}
        range={SETTING_RANGES.slugLength}
        {errors}
        path="customSlugs.minLength"
        {disabled}
    />

    <NumberSetting
        label={m.settings_custom_slugs_max()}
        bind:value={value.maxLength}
        range={SETTING_RANGES.slugLength}
        {errors}
        path="customSlugs.maxLength"
        {disabled}
    />
</div>

<SettingCheckbox
    label={m.settings_custom_slugs_reuse()}
    help={m.settings_custom_slugs_reuse_help()}
    bind:checked={value.reuse}
    {disabled}
/>
