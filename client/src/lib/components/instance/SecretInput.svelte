<script lang="ts">
    /**
     * Field of a secret of the settings (a key, a password, a signing secret), which the API never sends back. Left
     * empty, it keeps the secret the instance holds (`null`); typed, it replaces it. While one is set, a "Remove"
     * button asks the API to drop it (an empty string), and "Keep" takes that back before the settings are saved.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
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
        help: string;
        error?: string;
        disabled?: boolean;
    } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    let shown = $state( false );

    const isRemoved = $derived( value === "" );
    const canRemove = $derived( isSet && !isRemoved );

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
            autocomplete="new-password"
            spellcheck={false}
            aria-invalid={error !== undefined}
            aria-describedby={helpId}
        >
            {#snippet right()}
                <PasswordReveal bind:shown />
            {/snippet}
        </Input>

        {#if canRemove}
            <Button color="alternative" {disabled} onclick={() => ( value = "" )}>{m.settings_secret_remove()}</Button>
        {:else if isRemoved}
            <Button color="alternative" {disabled} onclick={() => ( value = null )}>{m.settings_secret_keep()}</Button>
        {/if}
    </div>

    <Helper class={[ "mt-1.5", error ? HELPER_TONE.error : HELPER_TONE.help ]} id={helpId}>
        {error ?? status}
    </Helper>
</div>
