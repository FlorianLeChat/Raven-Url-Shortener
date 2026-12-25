<script lang="ts">
    /**
     * Field of the deletion of the unvisited links: the days without a visit after which the server deletes one.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import NumberSetting from "./NumberSetting.svelte";
    import { SETTING_RANGES } from "#lib/config/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "unvisitedLinks" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<div class="sm:max-w-80">
    <NumberSetting
        label={m.settings_unvisited_days()}
        help={m.settings_unvisited_days_help()}
        bind:value={value.days}
        range={SETTING_RANGES.unvisitedDays}
        {errors}
        path="unvisitedLinks.days"
        {disabled}
    />
</div>
