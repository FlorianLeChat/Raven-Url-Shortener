<script lang="ts">
    /**
     * Segmented progress bar of the steps of a page, those of the shortener unless the page gives its own: three
     * columns, or four for the setup page. A finished step carries a check mark in place of its number and the current
     * one is announced with `aria-current`. From 640px it keeps its width whatever the length of the lead beside it, so
     * it stays in place from one step to the next, and a label only wraps when the
     * reader enlarges the text.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { SHORTENER_STEPS, type StepItem } from "#lib/config/steps.js";

    let { current, steps = SHORTENER_STEPS }: { current: string; steps?: StepItem[] } = $props();

    const currentIndex = $derived( steps.findIndex( ( step ) => step.id === current ) );
</script>

<ol class={[ "grid w-full gap-1.5 sm:w-96 sm:shrink-0", steps.length > 3 ? "grid-cols-4" : "grid-cols-3" ]} aria-label={m.steps_label()}>
    {#each steps as step, index ( step.id )}
        {const isDone = $derived( index < currentIndex );}
        {const isCurrent = $derived( index === currentIndex );}
        <li
            class={[ "grid min-w-0 content-start gap-2 text-xs", isDone || isCurrent ? "text-zinc-950 dark:text-zinc-50" : "text-zinc-500 dark:text-zinc-400" ]}
            aria-current={isCurrent ? "step" : undefined}
        >
            <span
                class={[ "h-1.5 rounded-full", isDone || isCurrent ? "bg-primary-600" : "bg-zinc-100 dark:bg-zinc-800" ]}
                data-bar={isDone || isCurrent ? "main" : undefined}
            ></span>

            <span class={[ "inline-flex items-start gap-x-1", isCurrent && "font-medium", steps.length > 3 && "max-[22.5rem]:flex-col" ]}>
                {#if isDone}
                    <Icon name="check" class="mt-0.5 size-3 shrink-0" />
                {:else}
                    {index + 1}.
                {/if}
                <span class="min-w-0 wrap-anywhere">{step.label()}</span>
            </span>
        </li>
    {/each}
</ol>
