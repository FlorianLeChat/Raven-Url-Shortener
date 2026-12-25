<script lang="ts">
    /**
     * Good practice banner of the second step: the raven's advice, one line per habit worth taking (the link
     * management, a password, an end of life), each ticked once the options in place, filled in, follow it, and a
     * calmer title once they all do. The link management leads, since it cannot be added to a link afterwards. It reads
     * the options only and stores nothing. A pending tip is marked by a hand-written dot, which the icon set lacks. The
     * Flowbite `Alert` defaults to `role="alert"`, which would interrupt a screen reader on every visit: this advice
     * is a `note` instead.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";

    const options = $derived( shortener.options );
    const tips = $derived( [
        { text: m.options_tips_management(), applied: options.apiManagement },
        { text: m.options_tips_password(), applied: options.hasPassword },
        { text: m.options_tips_end(), applied: options.hasEnd }
    ] );
    const allApplied = $derived( tips.every( ( tip ) => tip.applied ) );
    const titleId = $props.id();
</script>

<Alert
    class="mb-5 flex items-start gap-3 border border-primary-200 bg-primary-50 text-primary-900 dark:border-primary-900 dark:bg-primary-950/40 dark:text-primary-100"
    role="note"
    aria-labelledby={titleId}
>
    {#snippet icon()}
        <Icon name="shield" class="mt-0.5 size-4.5 shrink-0" />
    {/snippet}

    <strong class="block font-semibold" id={titleId}>
        {allApplied ? m.options_tips_title_done() : m.options_tips_title()}
    </strong>

    <ul class="mt-2 grid gap-1.5">
        {#each tips as tip ( tip.text )}
            <li class="flex items-start gap-2">
                {#if tip.applied}
                    <Icon name="check" class="mt-0.75 size-3.5" />
                {:else}
                    <span class="grid size-3.5 shrink-0 place-items-center pt-1.5" aria-hidden="true">
                        <span class="size-1.5 rounded-full bg-current opacity-60"></span>
                    </span>
                {/if}

                <span>
                    {tip.text}
                    {#if tip.applied}
                        <span class="sr-only">({m.options_tips_applied()})</span>
                    {/if}
                </span>
            </li>
        {/each}
    </ul>
</Alert>
