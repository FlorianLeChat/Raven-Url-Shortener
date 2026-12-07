<script lang="ts">
    /**
     * Opens the hidden Hyperloop terminal when the reader types its secret word anywhere outside a field. The
     * terminal is imported on the first opening only, so no reader downloads it without asking for it. It renders
     * nothing until then.
     *
     * @author Claude
     */
    import { HYPERLOOP_SECRET } from "#lib/config/hyperloop.js";
    import type HyperloopTerminal from "./HyperloopTerminal.svelte";

    let Terminal = $state<typeof HyperloopTerminal>();
    let open = $state( false );
    let typed = "";

    /**
     * Whether a key goes to a control where the reader writes, where the secret word must never be caught.
     *
     * @param target Element the key was pressed on.
     * @author Claude
     */
    const isWritable = ( target: EventTarget | null ): boolean =>
    {
        const isElement = target instanceof HTMLElement;

        return isElement && ( target.isContentEditable || target.matches( "input, textarea, select" ) );
    };

    /**
     * Keeps the last letters typed and opens the terminal once they spell the secret word.
     *
     * @param event Key pressed on the page.
     * @author Claude
     */
    const onkeydown = async ( event: KeyboardEvent ): Promise<void> =>
    {
        const isShortcut = event.ctrlKey || event.metaKey || event.altKey;
        const isLetter = event.key.length === 1;

        if ( open || isShortcut || !isLetter || isWritable( event.target ) )
        {
            return;
        }

        typed = ( typed + event.key.toLowerCase() ).slice( -HYPERLOOP_SECRET.length );

        if ( typed !== HYPERLOOP_SECRET )
        {
            return;
        }

        typed = "";
        Terminal ??= ( await import( "./HyperloopTerminal.svelte" ) ).default;
        open = true;
    };
</script>

<svelte:window {onkeydown} />

{#if Terminal && open}
    <Terminal bind:open />
{/if}
