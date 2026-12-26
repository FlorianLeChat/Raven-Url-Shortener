<script lang="ts">
    /**
     * List of the settings of the instance typed one item a line: its label, the Flowbite `Textarea`, and a helper line
     * that turns red with the refusal of the API for this list or one of its items. The items are bound line by line,
     * so a blank line never reaches the API.
     *
     * @author Claude
     */
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import Textarea from "flowbite-svelte/Textarea.svelte";

    let {
        label,
        value = $bindable(),
        rows = 3,
        help,
        error,
        placeholder,
        disabled = false
    }: {
        label: string;
        value: string[];
        rows?: number;
        help: string;
        error?: string;
        placeholder?: string;
        disabled?: boolean;
    } = $props();

    const LINE_BREAK = /\r?\n/;

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    let text = $derived( value.join( "\n" ) );

    /**
     * Keeps the typed items, one a line, without the blank ones.
     *
     * @param typed Content of the field.
     * @author Claude
     */
    const readLines = ( typed: string ): void =>
    {
        text = typed;
        const lines = typed.split( LINE_BREAK ).map( ( line ) => line.trim() );

        value = lines.filter( ( line ) => line !== "" );
    };
</script>

<div class="min-w-0">
    <Label class="mb-1.5" for={fieldId}>{label}</Label>

    <Textarea
        id={fieldId}
        class={[
            "w-full font-mono",
            error
                ? "border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/30 dark:text-red-200"
                : "dark:border-gray-600 dark:bg-gray-700"
        ]}
        {rows}
        bind:value={() => text, readLines}
        {placeholder}
        {disabled}
        autocapitalize="none"
        spellcheck={false}
        aria-invalid={error !== undefined}
        aria-describedby={helpId}
    />

    <Helper class={[ "mt-1.5 max-w-reading", error ? HELPER_TONE.error : HELPER_TONE.help ]} id={helpId}>
        {error ?? help}
    </Helper>
</div>
