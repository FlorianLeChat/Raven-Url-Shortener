<script lang="ts">
    /**
     * Bar pinned to the bottom of a narrow screen while the summary of the options is still below it, so the reader
     * of a long options step always sees how to finish. Once nothing is missing, as for a reader who accepted the
     * documents on an earlier visit, its button creates the links at once, under the warning the summary would give
     * (`note`). Until then it brings the summary into view and moves the focus to what the creation waits for: the
     * consent checkbox while it is unticked, the create button otherwise, found by its identifier since the key entry
     * of the summary holds buttons before it. It hides as soon as the summary enters
     * the screen or has been scrolled past, and never shows on wide screens, where the summary stays in view beside
     * the options. The bar is hand-written layout around a Flowbite button.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";

    let { target, createId, ready, busy, note, label, oncreate }: {
        target: HTMLElement | undefined;
        createId: string;
        ready: boolean;
        busy: boolean;
        note: string | null;
        label: Snippet;
        oncreate: ( event: MouseEvent ) => void;
    } = $props();

    const noteId = $props.id();

    let isBelow = $state( false );

    /**
     * Moves the bar to the end of the body. The step that holds it rises in with an animation, and an ancestor with a
     * transform becomes the box a fixed element is placed in: inside the step, the bar would follow the step down the
     * page instead of staying on the screen.
     *
     * @param bar Element of the bar.
     * @returns Removes the bar when it closes.
     * @author Claude
     */
    const toBody = ( bar: HTMLElement ): ( () => void ) =>
    {
        document.body.append( bar );

        return () => bar.remove();
    };

    $effect( () =>
    {
        if ( !target )
        {
            return;
        }

        const observer = new IntersectionObserver( ( [ entry ] ) =>
        {
            isBelow = !entry.isIntersecting && entry.boundingClientRect.top > 0;
        } );

        observer.observe( target );

        return () => observer.disconnect();
    } );

    /**
     * Scrolls to the summary, smoothly unless the reader asked for reduced motion, and focuses the next control the
     * creation needs.
     *
     * @author Claude
     */
    const jump = (): void =>
    {
        const prefersReducedMotion = window.matchMedia( "(prefers-reduced-motion: reduce)" ).matches;
        const consentBox = target?.querySelector<HTMLElement>( "input[type=checkbox]:not(:checked)" );
        const createButton = document.getElementById( createId );
        const nextControl = consentBox ?? createButton;

        target?.scrollIntoView( { block: "start", behavior: prefersReducedMotion ? "auto" : "smooth" } );
        nextControl?.focus( { preventScroll: true } );
    };
</script>

{#if isBelow}
    <div
        class={[
            "fixed inset-x-0 bottom-0 z-30 border-t border-zinc-200 bg-white/95 px-4 pt-3 lg:hidden",
            "pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-zinc-800 dark:bg-zinc-950/95"
        ]}
        data-bottom-bar
        {@attach toBody}
    >
        {#if ready}
            {#if note}
                <P class="mb-2 text-xs text-zinc-600 dark:text-zinc-400" id={noteId}>{note}</P>
            {/if}

            <Button class="w-full gap-2" color="primary" disabled={busy} aria-describedby={note ? noteId : undefined} onclick={oncreate}>
                {@render label()}
            </Button>
        {:else}
            <Button class="w-full gap-2" color="primary" onclick={jump}>
                {m.summary_jump()}
                <Icon name="chevronDown" />
            </Button>
        {/if}
    </div>
{/if}
