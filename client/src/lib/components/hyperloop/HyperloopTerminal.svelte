<script lang="ts">
    /**
     * Hidden terminal that plays the Hyperloop story, in the phosphor look of the author's Terminal Stories: cyan
     * text typed on black, scanlines and an iteration counter that climbs each time the armour wakes up again. It fills
     * a Flowbite `Modal` in fullscreen, without the library's close button, whose name is in English: its own quit
     * button is translated, and Escape closes it too. The typed text is hidden from assistive technologies, which
     * read the whole scene at once instead. When the reader asks the system to reduce motion, the text appears at
     * once and the counter of the endless ending shows infinity instead of spinning. Every ending also points to the
     * author's Terminal Stories, for more stories. Its paragraphs are hand-written: the terminal keeps the raw
     * phosphor look, which the gray and white text colours of the Flowbite `P` would override.
     *
     * @author Claude
     */
    import { onMount, tick } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import Kbd from "flowbite-svelte/Kbd.svelte";
    import * as m from "#lib/locales/messages.js";
    import Modal from "flowbite-svelte/Modal.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import {
        TERMINAL_STORIES,
        HYPERLOOP_SCENES,
        type HyperloopTarget,
        type HyperloopSceneId
    } from "#lib/config/hyperloop-story.js";

    let { open = $bindable( false ) }: { open?: boolean } = $props();

    const CHARACTERS_PER_TICK = 2;
    const TYPE_DELAY_MS = 20;
    const SPIN_DELAY_MS = 90;

    let sceneId = $state<HyperloopSceneId>( "boot" );
    let iteration = $state( 1 );
    let typed = $state( 0 );
    let reduceMotion = $state( false );
    let choiceList = $state<HTMLElement>();

    let typeTimer: ReturnType<typeof setInterval> | undefined;
    let spinTimer: ReturnType<typeof setInterval> | undefined;

    const scene = $derived( HYPERLOOP_SCENES[ sceneId ] );
    const hasEcho = $derived( iteration > 1 && scene.echo !== undefined );
    const lines = $derived( [ ...scene.lines, ...( hasEcho && scene.echo ? [ scene.echo ] : [] ) ].map( ( line ) => line() ) );
    const fullLength = $derived( lines.reduce( ( total, line ) => total + line.length, 0 ) );
    const isTyped = $derived( typed >= fullLength );
    const isEndless = $derived( scene.ending === "bad" && reduceMotion );

    const iterationLabel = $derived(
        isEndless ? m.hyperloop_iteration_infinite() : m.hyperloop_iteration( { count: String( iteration ).padStart( 2, "0" ) } )
    );

    /**
     * The part of each line typed so far, without the lines not started yet.
     *
     * @author Claude
     */
    const visibleLines = $derived.by( () =>
    {
        let left = typed;

        return lines.map( ( line ) =>
        {
            const part = line.slice( 0, Math.max( 0, left ) );

            left -= line.length;

            return part;
        } ).filter( ( part ) => part.length > 0 );
    } );

    /**
     * Stops the typing and the spinning counter.
     *
     * @author Claude
     */
    const stopTimers = (): void =>
    {
        clearInterval( typeTimer );
        clearInterval( spinTimer );
    };

    /**
     * Types the current scene from its first character, or shows it whole when motion is reduced.
     *
     * @author Claude
     */
    const startTyping = (): void =>
    {
        typed = reduceMotion ? fullLength : 0;

        if ( reduceMotion )
        {
            return;
        }

        typeTimer = setInterval( () =>
        {
            typed += CHARACTERS_PER_TICK;

            if ( typed >= fullLength )
            {
                clearInterval( typeTimer );
            }
        }, TYPE_DELAY_MS );
    };

    /**
     * Shows the rest of the scene at once, then moves the focus to its first choice, since the skip button the
     * focus was on leaves the page.
     *
     * @author Claude
     */
    const skip = async (): Promise<void> =>
    {
        clearInterval( typeTimer );
        typed = fullLength;

        await tick();

        choiceList?.querySelector( "button" )?.focus();
    };

    /**
     * Follows a choice: to another scene, back to the boot with one more iteration, to the first iteration again,
     * or out of the terminal. The endless ending sets the counter spinning.
     *
     * @param target Where the choice leads.
     * @author Claude
     */
    const go = ( target: HyperloopTarget ): void =>
    {
        stopTimers();

        if ( target === "close" )
        {
            open = false;

            return;
        }

        if ( target === "loop" )
        {
            iteration++;
            sceneId = "boot";
        }
        else if ( target === "restart" )
        {
            iteration = 1;
            sceneId = "boot";
        }
        else
        {
            sceneId = target;
        }

        startTyping();

        if ( scene.ending === "bad" && !reduceMotion )
        {
            spinTimer = setInterval( () => iteration++, SPIN_DELAY_MS );
        }
    };

    onMount( () =>
    {
        reduceMotion = window.matchMedia( "(prefers-reduced-motion: reduce)" ).matches;

        startTyping();

        return stopTimers;
    } );
</script>

<Modal
    class="bg-black text-cyan-300 dark:bg-black"
    classes={{ body: "h-full p-0 space-y-0" }}
    bind:open
    fullscreen
    size="none"
    dismissable={false}
    aria-label={m.hyperloop_title()}
>
    <div class="terminal relative flex h-full flex-col font-mono">
        <header class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-cyan-900 px-4 py-3 text-xs tracking-widest uppercase">
            <span>{m.hyperloop_title()}</span>

            <span class="ms-auto tabular-nums">{iterationLabel}</span>

            <Button
                class="gap-2 border border-cyan-800 bg-transparent px-3 py-1.5 text-xs text-cyan-300 hover:bg-cyan-950 hover:text-cyan-300 focus-within:text-cyan-300 focus-within:ring-cyan-800 dark:bg-transparent dark:text-cyan-300 dark:hover:bg-cyan-950 dark:hover:text-cyan-300 dark:focus-within:text-cyan-300"
                size="xs"
                color="alternative"
                onclick={() => go( "close" )}
            >
                {m.hyperloop_quit()}
                <Kbd class="hidden border-cyan-800 bg-cyan-950 px-1.5 py-0.5 text-cyan-300 dark:border-cyan-800 dark:bg-cyan-950 dark:text-cyan-300 sm:inline">
                    {m.hyperloop_quit_key()}
                </Kbd>
            </Button>
        </header>

        <div class="mx-auto w-full max-w-3xl flex-1 overflow-y-auto px-4 py-8 sm:px-6 sm:py-12">
            <div class="grid gap-4 leading-relaxed sm:text-lg" aria-hidden="true">
                {#each visibleLines as line, index ( index )}
                    <p>
                        {line}{#if !isTyped && index === visibleLines.length - 1}
                            <span class="ms-0.5 inline-block h-[1.1em] w-[0.6ch] translate-y-1 bg-cyan-300 motion-safe:animate-pulse"></span>
                        {/if}
                    </p>
                {/each}
            </div>

            <div class="sr-only" aria-live="polite">
                {#each lines as line, index ( index )}
                    <p>{line}</p>
                {/each}
            </div>

            {#if isTyped}
                <ul class="mt-10 grid gap-2" bind:this={choiceList}>
                    {#each scene.choices as choice ( choice.next )}
                        <li>
                            <Button
                                class="w-full justify-start gap-3 border border-cyan-900 bg-transparent px-4 py-3 text-start font-mono text-cyan-300 hover:bg-cyan-950 hover:text-cyan-100 focus-within:ring-cyan-800 dark:bg-transparent"
                                color="alternative"
                                onclick={() => go( choice.next )}
                            >
                                <span aria-hidden="true">&gt;</span>
                                {choice.label()}
                            </Button>
                        </li>
                    {/each}
                </ul>

                {#if scene.ending}
                    <p class="mt-8 text-sm text-cyan-500">
                        {m.hyperloop_more_stories()}
                        <A
                            class="font-medium text-cyan-300 underline underline-offset-4 hover:text-cyan-100"
                            href={TERMINAL_STORIES.url}
                            target="_blank"
                            rel="external noopener noreferrer author"
                        >{TERMINAL_STORIES.name}</A>.
                    </p>
                {/if}
            {:else}
                <Button
                    class="mt-10 border border-cyan-900 bg-transparent px-3 py-1.5 font-mono text-xs text-cyan-500 hover:bg-cyan-950 focus-within:ring-cyan-800 dark:bg-transparent"
                    size="xs"
                    color="alternative"
                    data-autofocus
                    onclick={skip}
                >
                    {m.hyperloop_skip()}
                </Button>
            {/if}
        </div>
    </div>
</Modal>

<style>
    .terminal
    {
        text-shadow: 0 0 6px rgb(34 211 238 / 0.45);
    }

    .terminal::after
    {
        position: absolute;
        inset: 0;
        background: repeating-linear-gradient(to bottom, rgb(0 0 0 / 0.25) 0 1px, transparent 1px 3px);
        content: "";
        pointer-events: none;
    }
</style>
