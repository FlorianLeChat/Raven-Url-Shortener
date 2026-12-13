<script lang="ts">
    /**
     * Button copying a text, which confirms the copy for two seconds. The confirmation is announced to
     * screen readers through a polite live region: the visible label of a text button, or a hidden one beside the
     * stable name of an icon button, since a changed `aria-label` is not read out by every screen reader.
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

    let copied = $state( false );

    const copy = async () =>
    {
        copied = await copyText( text );

        setTimeout( () => ( copied = false ), 2000 );
    };
</script>

<Button
    class={iconOnly ? "size-11 p-0 sm:size-8" : "min-h-11 gap-1.5 sm:min-h-0"}
    size="xs"
    {color}
    onclick={copy}
    aria-label={iconOnly ? label : undefined}
>
    <Icon name={copied ? "check" : "copy"} class="size-3.5" />

    {#if iconOnly}
        <span class="sr-only" aria-live="polite">{copied ? m.common_copied() : ""}</span>
    {:else}
        <span aria-live="polite">{copied ? m.common_copied() : label}</span>
    {/if}
</Button>
