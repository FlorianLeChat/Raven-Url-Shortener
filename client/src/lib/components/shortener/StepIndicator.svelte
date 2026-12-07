<script lang="ts">
    /**
     * Segmented progress bar of the three steps. A finished step carries a check mark and the current
     * one is announced with `aria-current`.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import type { Step } from "#lib/state/shortener.svelte.js";

    let { current }: { current: Step } = $props();

    const steps: { id: Step; label: () => string }[] = [
        { id: "addresses", label: m.steps_addresses },
        { id: "options", label: m.steps_options },
        { id: "results", label: m.steps_results }
    ];

    const currentIndex = $derived( steps.findIndex( ( step ) => step.id === current ) );
</script>

<ol class="grid w-full grid-cols-3 gap-1.5 sm:w-96" aria-label={m.steps_label()}>
    {#each steps as step, index ( step.id )}
        {@const isDone = index < currentIndex}
        {@const isCurrent = index === currentIndex}
        <li
            class={[ "grid gap-2 text-xs", isDone || isCurrent ? "text-zinc-950 dark:text-zinc-50" : "text-zinc-500 dark:text-zinc-400" ]}
            aria-current={isCurrent ? "step" : undefined}
        >
            <span
                class={[ "h-1.5 rounded-full", isDone || isCurrent ? "bg-primary-600" : "bg-zinc-100 dark:bg-zinc-800" ]}
            ></span>

            <span class={[ "inline-flex items-center gap-1.5", isCurrent && "font-medium" ]}>
                {#if isDone}
                    <Icon name="check" class="size-3" />
                {/if}
                {index + 1}. {step.label()}
            </span>
        </li>
    {/each}
</ol>
