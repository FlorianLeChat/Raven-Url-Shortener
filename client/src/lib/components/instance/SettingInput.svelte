<script lang="ts">
    /**
     * One field of the settings of the instance: its label, the Flowbite `Input`, and a helper line that turns red with
     * the refusal of the API for this field. A warning (`warning`) comes under it, in amber, and refuses nothing. A
     * number field binds a number; a machine value (an address, a host, an identifier) is written in mono.
     *
     * @author Claude
     */
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";

    let {
        label,
        value = $bindable(),
        type = "text",
        help,
        error,
        warning,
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
        warning?: string;
        mono?: boolean;
        placeholder?: string;
        min?: number;
        max?: number;
        disabled?: boolean;
        onblur?: () => void;
    } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;
    const warningId = `${ fieldId }-warning`;
    const hasHelper = $derived( error !== undefined || help !== undefined );
    const describedBy = $derived( [ hasHelper && helpId, warning && warningId ].filter( Boolean ).join( " " ) || undefined );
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
        data-warning={warning ? "" : undefined}
        aria-invalid={error !== undefined}
        aria-describedby={describedBy}
    />

    {#if hasHelper}
        <Helper class={[ "mt-1.5 max-w-reading", error ? HELPER_TONE.error : HELPER_TONE.help ]} id={helpId}>
            {error ?? help}
        </Helper>
    {/if}

    {#if warning}
        <Helper class={[ "mt-1.5 flex max-w-reading items-start gap-1.5", HELPER_TONE.warning ]} id={warningId}>
            <Icon name="alert" class="mt-0.5 size-3.5 shrink-0" />
            {warning}
        </Helper>
    {/if}
</div>
