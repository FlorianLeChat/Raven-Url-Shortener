<script lang="ts">
    /**
     * Fields of the Google Safe Browsing check: the API key, with the page of Google that explains how to get one, the
     * checks one visitor may have, and what happens to an address while Google gives no answer.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import NumberSetting from "./NumberSetting.svelte";
    import SettingCheckbox from "./SettingCheckbox.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import { SETTING_RANGES, SAFE_BROWSING_GUIDE_URL } from "#lib/config/settings.js";

    let {
        value = $bindable(),
        errors,
        hasKey,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "safeBrowsing" ];
        errors: Record<string, string>;
        hasKey: boolean;
        disabled?: boolean;
    } = $props();
</script>

<div>
    <SecretInput
        label={m.settings_safe_browsing_key()}
        bind:value={value.apiKey}
        isSet={hasKey}
        help={m.settings_safe_browsing_key_help()}
        error={findFieldError( errors, "safeBrowsing.apiKey" )}
        {disabled}
    />

    <P class="mt-1 text-sm">
        <A class="gap-1 py-0.5 text-primary-700 dark:text-primary-400 max-sm:min-h-11" href={SAFE_BROWSING_GUIDE_URL} target="_blank" rel="external noopener noreferrer">
            {m.settings_safe_browsing_guide()}
            <NewTabMark />
        </A>
    </P>
</div>

<div class="sm:max-w-80">
    <NumberSetting
        label={m.settings_safe_browsing_checks()}
        help={m.settings_safe_browsing_checks_help()}
        bind:value={value.checksPerClient}
        range={SETTING_RANGES.quota}
        {errors}
        path="safeBrowsing.checksPerClient"
        {disabled}
    />
</div>

<SettingCheckbox
    label={m.settings_safe_browsing_block()}
    help={m.settings_safe_browsing_block_help()}
    bind:checked={value.blockWhenUnavailable}
    {disabled}
/>
