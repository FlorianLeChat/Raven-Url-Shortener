<script lang="ts">
    /**
     * Button copying a text, which confirms the copy for two seconds, or says the browser refused it. The outcome is
     * announced to screen readers through a hidden polite region beside the button, which says it once and stays silent
     * when the label comes back. A changed `aria-label` is not read out by every screen reader. `name` completes the
     * label of a button repeated on the page, such as "Copy" beside each link.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import * as m from "#lib/locales/messages.js";
    import { copyText } from "#lib/utils/browser.js";
    import Button from "flowbite-svelte/Button.svelte";

    let {
        text,
        label,
        name,
        iconOnly = false,
        color = "alternative"
    }: { text: string; label: string; name?: string; iconOnly?: boolean; color?: "alternative" | "primary" } = $props();

    let outcome = $state<"copied" | "failed" | null>( null );

    const accessibleName = $derived( iconOnly ? label : name );
    const message = $derived( outcome === "copied" ? m.common_copied() : m.common_copy_failed() );

    const copy = async () =>
    {
        outcome = await copyText( text ) ? "copied" : "failed";

        setTimeout( () => ( outcome = null ), 2000 );
    };
</script>

<Button
    class={iconOnly ? "size-11 shrink-0 p-0 sm:size-8" : "min-h-11 gap-1.5 sm:min-h-0"}
    size="xs"
    {color}
    onclick={copy}
    aria-label={accessibleName}
>
    <Icon name={outcome === null ? "copy" : outcome === "copied" ? "check" : "error"} class="size-3.5" />

    {#if !iconOnly}
        {outcome ? message : label}
    {/if}
</Button>

<span class="sr-only" aria-live="polite">{outcome ? message : ""}</span>
