<script lang="ts">
    /**
     * Fields of the private API: the browser origins allowed to call it, one a line (`*` for any), and the private API
     * key the requests send. The origins are bound line by line, so a blank line never reaches the API.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SecretInput from "./SecretInput.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import Textarea from "flowbite-svelte/Textarea.svelte";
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

    const LINE_BREAK = /\r?\n/;

    const originsId = $props.id();
    const helpId = `${ originsId }-help`;
    const originsError = $derived( findFieldError( errors, "privateApi.allowedOrigins" ) );

    let originsText = $derived( value.allowedOrigins.join( "\n" ) );

    /**
     * Keeps the typed origins, one a line, without the blank ones.
     *
     * @param text Content of the field.
     * @author Claude
     */
    const readOrigins = ( text: string ): void =>
    {
        originsText = text;
        const lines = text.split( LINE_BREAK ).map( ( line ) => line.trim() );

        value.allowedOrigins = lines.filter( ( line ) => line !== "" );
    };
</script>

<div class="min-w-0">
    <Label class="mb-1.5" for={originsId}>{m.settings_private_api_origins()}</Label>

    <Textarea
        id={originsId}
        class={[
            "w-full font-mono",
            originsError
                ? "border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/30 dark:text-red-200"
                : "dark:border-gray-600 dark:bg-gray-700"
        ]}
        rows={3}
        bind:value={() => originsText, readOrigins}
        placeholder="https://url.example.org"
        {disabled}
        spellcheck={false}
        aria-invalid={originsError !== undefined}
        aria-describedby={helpId}
    />

    <Helper class={[ "mt-1.5", originsError ? HELPER_TONE.error : HELPER_TONE.help ]} id={helpId}>
        {originsError ?? m.settings_private_api_origins_help()}
    </Helper>
</div>

<SecretInput
    label={m.settings_private_api_key()}
    bind:value={value.key}
    isSet={hasKey}
    help={m.settings_private_api_key_help()}
    error={findFieldError( errors, "privateApi.key" )}
    {disabled}
/>
