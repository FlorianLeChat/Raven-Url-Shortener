<script module lang="ts">
    let hasShownStep = false;
</script>

<script lang="ts">
    /**
     * Title, introduction and progress of a step, side by side on wide screens, for the shortener or another page
     * walked through in steps (see StepIndicator). A step may open its title with a coloured keyword.
     *
     * Moving to another step removes the button that was pressed, which would leave the keyboard focus on the page
     * itself and the reader scrolled halfway down a step they never saw. Every step but the one shown when the page
     * opens takes the focus on its title, announced by screen readers, and brings the page back to its top.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import StepIndicator from "./StepIndicator.svelte";
    import type { StepItem } from "#lib/config/steps.js";
    import type { KeywordTone } from "#lib/config/keywords.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";

    let {
        step,
        title,
        lead,
        keyword,
        tone,
        steps
    }: { step: string; title: string; lead: string; keyword?: string; tone?: KeywordTone; steps?: StepItem[] } = $props();

    const titleId = $props.id();

    onMount( () =>
    {
        if ( hasShownStep )
        {
            window.scrollTo( { top: 0 } );
            document.getElementById( titleId )?.focus( { preventScroll: true } );
        }

        hasShownStep = true;
    } );
</script>

<div class="mb-6 flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between lg:gap-8">
    <div>
        <PageTitle id={titleId} {title} {keyword} {tone} focusable />

        <P class="mt-1.5 max-w-reading text-zinc-600 dark:text-zinc-400">{lead}</P>
    </div>

    <StepIndicator current={step} {steps} />
</div>
