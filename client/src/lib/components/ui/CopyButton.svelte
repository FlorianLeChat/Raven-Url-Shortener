<script lang="ts">
    /**
     * Button copying a text, which confirms the copy for two seconds, or says the browser refused it. The outcome is
     * announced to screen readers through a polite live region: the visible label of a text button, or a hidden one
     * beside the stable name of an icon button, since a changed `aria-label` is not read out by every screen reader.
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
        iconOnly = false,
        color = "alternative"
    }: { text: string; label: string; iconOnly?: boolean; color?: "alternative" | "primary" } = $props();

    let outcome = $state<"copied" | "failed" | null>( null );

    const message = $derived( outcome === "copied" ? m.common_copied() : m.common_copy_failed() );

    const copy = async () =>
    {
        outcome = await copyText( text ) ? "copied" : "failed";

        setTimeout( () => ( outcome = null ), 2000 );
    };
</script>

<Button
    class={iconOnly ? "size-11 p-0 sm:size-8" : "min-h-11 gap-1.5 sm:min-h-0"}
    size="xs"
    {color}
    onclick={copy}
    aria-label={iconOnly ? label : undefined}
>
    <Icon name={outcome === null ? "copy" : outcome === "copied" ? "check" : "error"} class="size-3.5" />

    {#if iconOnly}
        <span class="sr-only" aria-live="polite">{outcome ? message : ""}</span>
    {:else}
        <span aria-live="polite">{outcome ? message : label}</span>
    {/if}
</Button>
