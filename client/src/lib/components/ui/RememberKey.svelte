<script lang="ts">
    /**
     * Box asking this device to remember a link and its key, or every link just created, on the results and at the sign-in
     * of the management page. The line under it says what that exposes before the reader ticks it, and turns amber once
     * they have.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";

    let {
        checked = $bindable(),
        label = m.manage_remember_label(),
        warning = m.manage_remember_warning()
    }: { checked: boolean; label?: string; warning?: string } = $props();

    const helpId = $props.id();
</script>

<div class="grid gap-1">
    <Checkbox
        class="mt-0.5 shrink-0"
        classes={{ div: "items-start py-3 font-normal text-zinc-950 sm:py-1 dark:text-zinc-50" }}
        aria-describedby={helpId}
        bind:checked
    >
        {label}
    </Checkbox>

    <P
        class={[
            "flex max-w-reading items-start gap-1.5 ps-6 text-sm",
            checked ? "text-amber-900 dark:text-amber-200" : "text-zinc-600 dark:text-zinc-400"
        ]}
        id={helpId}
    >
        {#if checked}
            <Icon name="alert" class="mt-0.5 size-3.5 shrink-0" />
        {/if}

        {warning}
    </P>
</div>
