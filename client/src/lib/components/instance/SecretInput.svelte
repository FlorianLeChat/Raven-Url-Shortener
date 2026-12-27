<script lang="ts">
    /**
     * Field of a secret of the settings (a key, a password, a signing secret), which the API never sends back. Left
     * empty, it keeps the secret the instance holds (`null`); typed, it replaces it. While one is set, stars show in the
     * empty field and a "Remove" button asks the API to drop it (an empty string), which takes the stars away; "Keep"
     * takes that back before the settings are saved. Both are one button, so it keeps the focus.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import { SAVED_SECRET_PLACEHOLDER } from "#lib/config/secrets.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";

    let {
        label,
        value = $bindable(),
        isSet,
        help,
        error,
        disabled = false
    }: {
        label: string;
        value: string | null;
        isSet: boolean;
        help?: string;
        error?: string;
        disabled?: boolean;
    } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    let shown = $state( false );

    const isRemoved = $derived( value === "" );

    const status = $derived.by( () =>
    {
        if ( isRemoved )
        {
            return m.settings_secret_removed();
        }

        return isSet ? m.settings_secret_kept() : help;
    } );
</script>

<div class="min-w-0">
    <Label class="mb-1.5" for={fieldId}>{label}</Label>

    <div class="flex items-start gap-2">
        <Input
            id={fieldId}
            class="pe-10 font-mono"
            type={shown ? "text" : "password"}
            color={error ? "red" : "default"}
            bind:value={() => value ?? "", ( next ) => ( value = next === "" ? null : next )}
            disabled={disabled || isRemoved}
            placeholder={isSet && !isRemoved ? SAVED_SECRET_PLACEHOLDER : undefined}
            autocomplete="new-password"
            spellcheck={false}
            aria-invalid={error !== undefined}
            aria-describedby={error || status ? helpId : undefined}
        >
            {#snippet right()}
                <PasswordReveal bind:shown field={label} />
            {/snippet}
        </Input>

        {#if isSet}
            <Button color="alternative" {disabled} onclick={() => ( value = isRemoved ? null : "" )}>
                {isRemoved ? m.settings_secret_keep() : m.settings_secret_remove()}
            </Button>
        {/if}
    </div>

    <Helper class={[ "mt-1.5 max-w-reading", error ? HELPER_TONE.error : HELPER_TONE.help ]} id={helpId}>
        {error ?? status}
    </Helper>
</div>
