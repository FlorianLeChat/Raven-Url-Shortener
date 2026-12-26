<script lang="ts">
    /**
     * One field of the settings of the instance: its label, the Flowbite `Input`, and a helper line that turns red with
     * the refusal of the API for this field. A number field binds a number; a machine value (an address, a host, an
     * identifier) is written in mono.
     *
     * @author Claude
     */
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";

    let {
        label,
        value = $bindable(),
        type = "text",
        help,
        error,
        mono = false,
        placeholder,
        min,
        max,
        disabled = false,
        onblur
    }: {
        label: string;
        value: string | number;
        type?: "text" | "url" | "email" | "number";
        help?: string;
        error?: string;
        mono?: boolean;
        placeholder?: string;
        min?: number;
        max?: number;
        disabled?: boolean;
        onblur?: () => void;
    } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;
    const hasHelper = $derived( error !== undefined || help !== undefined );
</script>

<div class="min-w-0">
    <Label class="mb-1.5" for={fieldId}>{label}</Label>

    <Input
        id={fieldId}
        class={mono ? "font-mono" : "font-sans"}
        {type}
        color={error ? "red" : "default"}
        bind:value
        {placeholder}
        {min}
        {max}
        {disabled}
        {onblur}
        autocapitalize={mono ? "none" : undefined}
        autocomplete="off"
        spellcheck={false}
        aria-invalid={error !== undefined}
        aria-describedby={hasHelper ? helpId : undefined}
    />

    {#if hasHelper}
        <Helper class={[ "mt-1.5 max-w-reading", error ? HELPER_TONE.error : HELPER_TONE.help ]} id={helpId}>
            {error ?? help}
        </Helper>
    {/if}
</div>
