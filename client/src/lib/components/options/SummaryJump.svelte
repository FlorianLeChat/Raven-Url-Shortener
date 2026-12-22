<script lang="ts">
    /**
     * Bar pinned to the bottom of a narrow screen while the summary of the options is still below it, so the reader
     * of a long options step always sees how to finish. Its button brings the summary into view and moves the focus to
     * what the creation waits for: the consent checkbox while it is unticked, the create button otherwise, found by
     * its identifier since the key entry of the summary holds buttons before it. It hides as soon as the summary enters
     * the screen or has been scrolled past, and never shows on wide screens, where the summary stays in view beside
     * the options. The bar is hand-written layout around a Flowbite button.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";

    let { target, createId }: { target: HTMLElement | undefined; createId: string } = $props();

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
        <Button class="w-full gap-2" color="primary" onclick={jump}>
            {m.summary_jump()}
            <Icon name="chevronDown" />
        </Button>
    </div>
{/if}
