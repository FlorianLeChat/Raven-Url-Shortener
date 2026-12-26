<script lang="ts">
    /**
     * One option of the settings of the instance that is on or off within its group: the Flowbite `Checkbox`, its
     * label, and a helper line, aligned with the label, that says what it changes.
     *
     * @author Claude
     */
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";

    let {
        label,
        help,
        checked = $bindable(),
        disabled = false
    }: {
        label: string;
        help: string;
        checked: boolean;
        disabled?: boolean;
    } = $props();

    const helpId = $props.id();
</script>

<div>
    <Checkbox
        class="shrink-0"
        classes={{ div: "min-h-6 font-normal max-sm:py-2.5" }}
        bind:checked
        aria-describedby={helpId}
        {disabled}
    >
        {label}
    </Checkbox>

    <Helper class={[ "max-w-reading ps-6 max-sm:-mt-2 sm:mt-0.5", HELPER_TONE.help ]} id={helpId}>{help}</Helper>
</div>
