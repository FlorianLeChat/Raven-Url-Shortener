<script lang="ts" generics="T extends OperatorEvent">
    /**
     * Checkboxes of the events a webhook or an MQTT broker receives: those of a link by default, or the list given,
     * such as the events of the destinations of the operator. No box checked means every event, as the API reads an
     * empty list.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import type { OperatorEvent } from "#lib/api/types.js";
    import { LINK_EVENTS } from "#lib/config/shortener.js";

    let {
        selected = $bindable(),
        events = LINK_EVENTS as { value: T; label: () => string }[],
        disabled = false
    }: {
        selected: T[];
        events?: { value: T; label: () => string }[];
        disabled?: boolean;
    } = $props();

    const helpId = $props.id();

    const toggle = ( value: T, checked: boolean ) =>
    {
        selected = checked ? [ ...selected, value ] : selected.filter( ( event ) => event !== value );
    };
</script>

<fieldset {disabled} aria-describedby={helpId}>
    <legend class="mb-2 text-sm font-medium">{m.options_events_label()}</legend>

    <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-2">
        {#each events as event ( event.value )}
            <Checkbox
                class="shrink-0"
                checked={selected.includes( event.value )}
                {disabled}
                onchange={( change: Event ) => toggle( event.value, ( change.currentTarget as HTMLInputElement ).checked )}
            >
                {event.label()}
            </Checkbox>
        {/each}
    </div>

    <P class="mt-2 text-xs text-zinc-600 dark:text-zinc-400" id={helpId}>{m.options_events_help()}</P>
</fieldset>
