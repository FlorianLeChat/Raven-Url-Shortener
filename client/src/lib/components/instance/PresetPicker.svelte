<script lang="ts">
    /**
     * Security level of a group of settings: relaxed, normal (the defaults of a new instance) or hardened. Picking one
     * fills the fields, which can still be changed one by one: the line beside the control then says the values are
     * custom, and names the rows off the normal level when given (`differing`), and no level is chosen.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import SegmentedChoice from "#lib/components/ui/SegmentedChoice.svelte";
    import { SECURITY_LEVELS, type SecurityLevel } from "#lib/config/presets.js";

    let { legend, level, differing = [], disabled = false, describedby, onpick }: {
        legend: string;
        level: SecurityLevel | null;
        differing?: string[];
        disabled?: boolean;
        describedby?: string;
        onpick: ( level: SecurityLevel ) => void;
    } = $props();
</script>

<div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 max-sm:[&>fieldset]:w-full">
    <SegmentedChoice
        {legend}
        options={SECURITY_LEVELS}
        value={level}
        {disabled}
        {describedby}
        {onpick}
    />

    {#if level === null}
        <P class="text-sm text-zinc-600 dark:text-zinc-400">{differing.length === 0 ? m.settings_level_custom() : m.settings_level_custom_rows( { rows: differing.join( ", " ) } )}</P>
    {/if}
</div>
