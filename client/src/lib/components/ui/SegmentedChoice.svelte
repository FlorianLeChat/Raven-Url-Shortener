<script lang="ts" generics="Value extends string | number">
    /**
     * Choice of one value among a few short ones, as a segmented control: one radio button a value, so the arrow keys
     * move between them. None is chosen while the value is `null`. Flowbite's `ButtonToggleGroup` lets the reader
     * unselect the chosen value and gives no arrow keys, so the control is hand-written.
     *
     * @author Claude
     */
    let { legend, options, value, disabled = false, describedby, onpick }: {
        legend: string;
        options: { value: Value; label: () => string }[];
        value: Value | null;
        disabled?: boolean;
        describedby?: string;
        onpick: ( value: Value ) => void;
    } = $props();

    const name = $props.id();
</script>

<fieldset
    class="inline-flex gap-0.5 rounded-lg max-sm:flex max-sm:flex-wrap bg-zinc-100 p-1 disabled:opacity-50 dark:bg-zinc-800"
    {disabled}
    aria-describedby={describedby}
>
    <legend class="sr-only">{legend}</legend>

    {#each options as option ( option.value )}
        <label class="relative max-sm:flex-1">
            <input
                class="peer sr-only"
                type="radio"
                {name}
                value={option.value}
                checked={option.value === value}
                onchange={() => onpick( option.value )}
            />

            <span data-segment class="block cursor-pointer rounded-md px-3 py-2.5 text-center text-sm whitespace-nowrap max-sm:px-1 font-medium text-zinc-600 tabular-nums transition-colors duration-150 peer-checked:bg-white peer-checked:text-zinc-950 peer-checked:ring-1 peer-checked:ring-field-border peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500 peer-disabled:cursor-not-allowed hover:text-zinc-950 sm:py-1.5 dark:text-zinc-400 dark:peer-checked:bg-zinc-900 dark:peer-checked:text-zinc-50 dark:hover:text-zinc-50">
                {option.label()}
            </span>
        </label>
    {/each}
</fieldset>
