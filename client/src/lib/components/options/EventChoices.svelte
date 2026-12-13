<script lang="ts">
    /**
     * Checkboxes of the events a webhook or an MQTT broker receives. No box checked means every event,
     * as the API reads an empty list.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { LinkEvent } from "#lib/api/types.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { LINK_EVENTS } from "#lib/config/shortener.js";

    let { selected = $bindable() }: { selected: LinkEvent[] } = $props();

    const toggle = ( value: LinkEvent, checked: boolean ) =>
    {
        selected = checked ? [ ...selected, value ] : selected.filter( ( event ) => event !== value );
    };
</script>

<fieldset>
    <legend class="mb-2 text-sm font-medium">{m.options_events_label()}</legend>

    <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-2">
        {#each LINK_EVENTS as event ( event.value )}
            <Checkbox
                checked={selected.includes( event.value )}
                onchange={( change: Event ) => toggle( event.value, ( change.currentTarget as HTMLInputElement ).checked )}
            >
                {event.label()}
            </Checkbox>
        {/each}
    </div>

    <P class="mt-2 text-xs text-zinc-600 dark:text-zinc-400">{m.options_events_help()}</P>
</fieldset>
