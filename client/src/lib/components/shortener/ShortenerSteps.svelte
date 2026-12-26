<script lang="ts">
    /**
     * Steps of the shortening flow, one at a time, each rising in as it replaces the previous one. The steps follow
     * the history of the browser: its back button returns from the options or the results to the addresses, its
     * forward button goes back to the step it left. The page adopts the step the shortener kept when it opens on an
     * entry it did not write. Once mounted, it reads the features the administrator keeps open on the instance.
     * The addresses stay in this tab when the page loads again. The options do not, since they may hold passwords and
     * keys: a link that loads the page again, such as the one to the management page, asks first when one was changed.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { onMount, untrack } from "svelte";
    import AddressStep from "./AddressStep.svelte";
    import * as m from "#lib/locales/messages.js";
    import { access } from "#lib/state/access.svelte.js";
    import { writeAddressDraft } from "#lib/utils/address-draft.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { adoptStep, followStep } from "#lib/utils/history.js";
    import LeaveDialog from "#lib/components/ui/LeaveDialog.svelte";
    import OptionsStep from "#lib/components/options/OptionsStep.svelte";
    import ResultsStep from "#lib/components/results/ResultsStep.svelte";

    let hasOpened = false;
    let pendingLeave = $state<( () => void ) | null>( null );

    const holdsOptions = $derived( shortener.step !== "results" && shortener.hasOptions );

    onMount( () =>
    {
        shortener.restoreDraft();
        void access.load();
    } );

    $effect( () => writeAddressDraft( shortener.keptDraft ) );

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

<LeaveDialog
    title={m.manage_leave_changes_title()}
    text={m.shortener_leave_text()}
    hasUnsaved={holdsOptions}
    staysInMemory
    bind:pending={pendingLeave}
/>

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
