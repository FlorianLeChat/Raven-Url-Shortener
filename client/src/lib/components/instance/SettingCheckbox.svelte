<script lang="ts">
    /**
     * One option of the settings of the instance that is on or off within its group: the Flowbite `Checkbox`, its
     * label, and a helper line, aligned with the label, that says what it changes. On a phone the line
     * reaches over the foot of the 44px label and lets a tap through to it. A refusal (`error`) comes under it, in red.
     *
     * @author Claude
     */
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";

    let {
        label,
        help,
        error,
        checked = $bindable(),
        disabled = false
    }: {
        label: string;
        help: string;
        error?: string;
        checked: boolean;
        disabled?: boolean;
    } = $props();

    const helpId = $props.id();
    const errorId = `${ helpId }-error`;
</script>

<div>
    <Checkbox
        class="mt-0.5 shrink-0"
        classes={{ div: "min-h-6 items-start font-normal max-sm:min-h-11 max-sm:py-3" }}
        bind:checked
        aria-invalid={error !== undefined}
        aria-describedby={error ? `${ helpId } ${ errorId }` : helpId}
        {disabled}
    >
        {label}
    </Checkbox>

    <Helper class={[ "max-w-reading ps-6 max-sm:pointer-events-none max-sm:-mt-2.5 sm:mt-1", HELPER_TONE.help ]} id={helpId}>{help}</Helper>

    {#if error}
        <Helper class={[ "mt-1 max-w-reading ps-6", HELPER_TONE.error ]} id={errorId}>{error}</Helper>
    {/if}
</div>
