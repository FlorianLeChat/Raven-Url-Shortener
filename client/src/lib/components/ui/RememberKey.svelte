<script lang="ts">
    /**
     * Box asking this device to remember a link and its key, on the results and at the sign-in of the management page.
     * Once ticked, it warns that the key then stays readable in the browser.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";

    let { checked = $bindable() }: { checked: boolean } = $props();
</script>

<div class="grid gap-1">
    <Checkbox
        class="mt-0.5 shrink-0"
        classes={{ div: "items-start py-3 font-normal text-zinc-950 sm:py-1 dark:text-zinc-50" }}
        bind:checked
    >
        {m.manage_remember_label()}
    </Checkbox>

    {#if checked}
        <P class="flex max-w-reading items-start gap-1.5 ps-6 text-sm text-amber-900 dark:text-amber-200">
            <Icon name="alert" class="mt-0.5 size-3.5 shrink-0" />
            {m.manage_remember_warning()}
        </P>
    {/if}
</div>
