<script lang="ts">
    /**
     * Fields of the visit limit option: the number of visits and what happens once it is reached.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { MAX_VISITS_RANGE } from "#lib/config/shortener.js";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";

    const options = $derived( shortener.options );

    const actionChoices = [
        { value: "expire", title: m.options_max_visits_expire, help: m.options_max_visits_expire_help },
        { value: "delete", title: m.options_max_visits_delete, help: m.options_max_visits_delete_help }
    ] as const;
</script>

<div class="max-w-44">
    <Label class="mb-1.5" for="max-visits">{m.options_max_visits_label()}</Label>

    <Input
        id="max-visits"
        class="font-mono"
        type="number"
        min={MAX_VISITS_RANGE.min}
        max={MAX_VISITS_RANGE.max}
        color={options.maxVisitsProblem ? "red" : "default"}
        bind:value={options.maxVisits}
        aria-invalid={options.maxVisitsProblem !== null}
        aria-describedby="max-visits-help"
    />

    <Helper class={[ "mt-1.5", options.maxVisitsProblem && "text-red-700 dark:text-red-400" ]} id="max-visits-help">
        {options.maxVisitsProblem ? m.options_max_visits_problem() : m.options_max_visits_help()}
    </Helper>
</div>

<fieldset>
    <legend class="mb-2 text-sm font-medium">{m.options_max_visits_action()}</legend>

    <div class="grid gap-2.5 sm:grid-cols-2">
        {#each actionChoices as choice ( choice.value )}
            <RadioCard
                name="max-visits-action"
                value={choice.value}
                title={choice.title()}
                help={choice.help()}
                bind:group={options.maxVisitsAction}
            />
        {/each}
    </div>
</fieldset>
