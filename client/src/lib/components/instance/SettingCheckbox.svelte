<script lang="ts">
    /**
     * One option of the settings of the instance that is on or off within its group: the Flowbite `Checkbox`, its
     * label, and a helper line that says what it changes.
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
        classes={{ div: "min-h-6 font-normal" }}
        bind:checked
        aria-describedby={helpId}
        {disabled}
    >
        {label}
    </Checkbox>

    <Helper class={[ "mt-1.5 max-w-reading", HELPER_TONE.help ]} id={helpId}>{help}</Helper>
</div>
