<script lang="ts">
    /**
     * Name of an access key, shared by its creation and its change: whoever holds it. An empty name is refused before the
     * form is sent (`refusesName`).
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";

    let { name = $bindable(), disabled }: { name: string; disabled: boolean } = $props();

    const nameId = $props.id();
    const helpId = `${ nameId }-help`;

    let field = $state<HTMLInputElement | undefined>( undefined );
    let isMissing = $state( false );

    /**
     * Moves the focus to the field. Call it once the form is open.
     *
     * @author Claude
     */
    export const focus = (): void => field?.focus();

    /**
     * Refuses an empty name: the field says so and takes the focus. Call it before the form is sent.
     *
     * @returns Whether a name has to be typed first.
     * @author Claude
     */
    export const refusesName = (): boolean =>
    {
        isMissing = name.trim() === "";

        if ( isMissing )
        {
            focus();
        }

        return isMissing;
    };
</script>

<div class="grid max-w-md gap-1.5">
    <Label for={nameId}>{m.keys_name()}</Label>

    <Input
        id={nameId}
        color={isMissing ? "red" : "default"}
        bind:value={name}
        bind:elementRef={field}
        oninput={() => ( isMissing = false )}
        {disabled}
        autocomplete="off"
        maxlength={100}
        aria-invalid={isMissing}
        aria-describedby={helpId}
    />

    <Helper class="text-red-700 empty:absolute dark:text-red-400" id={helpId} role="status">
        {isMissing ? m.keys_name_missing() : ""}
    </Helper>
</div>
