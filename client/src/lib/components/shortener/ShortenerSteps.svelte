<script lang="ts">
    /**
     * Steps of the shortening flow, one at a time, each rising in as it replaces the previous one. The steps follow
     * the history of the browser: its back button returns from the options or the results to the addresses, its
     * forward button goes back to the step it left. The page adopts the step the shortener kept when it opens on an
     * entry it did not write. Once mounted, it reads the features the administrator keeps open on the instance.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { onMount, untrack } from "svelte";
    import AddressStep from "./AddressStep.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { adoptStep, followStep } from "#lib/utils/history.js";
    import OptionsStep from "#lib/components/options/OptionsStep.svelte";
    import ResultsStep from "#lib/components/results/ResultsStep.svelte";

    let hasOpened = false;

    onMount( () =>
    {
        void access.load();
    } );

    $effect( () =>
    {
        const wanted = page.state.step;

        untrack( () =>
        {
            const isFirstEntry = !hasOpened && wanted === undefined;

            hasOpened = true;

            if ( isFirstEntry )
            {
                adoptStep();
            }
            else
            {
                followStep( wanted ?? "addresses" );
            }
        } );
    } );
</script>

{#key shortener.step}
    <div class="motion-safe:animate-rise">
        {#if shortener.step === "addresses"}
            <AddressStep />
        {:else if shortener.step === "options"}
            <OptionsStep />
        {:else}
            <ResultsStep />
        {/if}
    </div>
{/key}
