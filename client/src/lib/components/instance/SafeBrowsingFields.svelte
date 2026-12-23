<script lang="ts">
    /**
     * Fields of the Google Safe Browsing check: the API key, with the page of Google that explains how to get one, and
     * what happens to an address while Google gives no answer.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { findFieldError } from "#lib/utils/settings.js";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import { HELPER_TONE, SAFE_BROWSING_GUIDE_URL } from "#lib/config/settings.js";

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

    const blockHelpId = $props.id();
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
        <A class="gap-1 py-0.5 max-sm:min-h-11" href={SAFE_BROWSING_GUIDE_URL} target="_blank" rel="external noopener noreferrer">
            {m.settings_safe_browsing_guide()}
            <NewTabMark />
        </A>
    </P>
</div>

<div>
    <Checkbox
        class="shrink-0"
        classes={{ div: "min-h-6 font-normal" }}
        bind:checked={value.blockWhenUnavailable}
        aria-describedby={blockHelpId}
        {disabled}
    >
        {m.settings_safe_browsing_block()}
    </Checkbox>

    <Helper class={[ "mt-1.5 max-w-reading", HELPER_TONE.help ]} id={blockHelpId}>
        {m.settings_safe_browsing_block_help()}
    </Helper>
</div>
