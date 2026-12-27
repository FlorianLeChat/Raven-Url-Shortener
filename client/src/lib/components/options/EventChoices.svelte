<script lang="ts" generics="T extends OperatorEvent">
    /**
     * Events a webhook or an MQTT broker receives: all of them, or the ones ticked in a list, those of a link by
     * default, or the list given, such as the events of the destinations of the operator. Choosing starts with every
     * box ticked, and the last one left cannot be unticked: the API reads an empty list as every event, the opposite
     * of what a reader who unticked everything asked for. The name of the group tells the destination (`channel`) to a
     * screen reader, since a page may hold both.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Radio from "flowbite-svelte/Radio.svelte";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import type { OperatorEvent } from "#lib/api/types.js";
    import { LINK_EVENTS } from "#lib/config/shortener.js";

    let {
        selected = $bindable(),
        channel,
        events = LINK_EVENTS as { value: T; label: () => string }[],
        disabled = false
    }: {
        selected: T[];
        channel: string;
        events?: { value: T; label: () => string }[];
        disabled?: boolean;
    } = $props();

    const groupId = $props.id();
    const helpId = `${ groupId }-help`;
    let scope = $derived<"all" | "some">( selected.length === 0 ? "all" : "some" );

    const isLast = $derived( selected.length === 1 );

    const scopes = [
        { value: "all", label: m.options_events_all },
        { value: "some", label: m.options_events_some }
    ] as const;

    /**
     * Sends every event, or only those ticked, every one of them to start with.
     *
     * @param chosen Scope chosen.
     * @author Claude
     */
    const choose = ( chosen: "all" | "some" ): void =>
    {
        selected = chosen === "all" ? [] : events.map( ( event ) => event.value );
    };

    const toggle = ( value: T, checked: boolean ) =>
    {
        selected = checked ? [ ...selected, value ] : selected.filter( ( event ) => event !== value );
    };
</script>

<fieldset {disabled}>
    <legend class="mb-2 text-sm font-medium">{m.options_events_label()} <span class="sr-only">({channel})</span></legend>

    <div class="flex flex-wrap gap-x-6">
        {#each scopes as choice ( choice.value )}
            <Radio
                class="shrink-0"
                classes={{ label: "min-h-11 font-normal sm:min-h-8" }}
                name={groupId}
                value={choice.value}
                {disabled}
                bind:group={scope}
                onchange={() => choose( choice.value )}
            >
                {choice.label()}
            </Radio>
        {/each}
    </div>

    {#if selected.length > 0}
        <div class="mt-1 grid gap-x-4 sm:grid-cols-2" role="group" aria-label={m.options_events_some()} aria-describedby={helpId}>
            {#each events as event ( event.value )}
                <Checkbox
                    class="shrink-0"
                    classes={{ div: "min-h-11 font-normal sm:min-h-8" }}
                    checked={selected.includes( event.value )}
                    disabled={disabled || ( isLast && selected.includes( event.value ) )}
                    onchange={( change: Event ) => toggle( event.value, ( change.currentTarget as HTMLInputElement ).checked )}
                >
                    {event.label()}
                </Checkbox>
            {/each}
        </div>

        <P class="mt-1 text-xs text-zinc-600 dark:text-zinc-400" id={helpId}>{m.options_events_help()}</P>
    {/if}
</fieldset>
