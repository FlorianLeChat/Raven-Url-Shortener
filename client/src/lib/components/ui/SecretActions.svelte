<script lang="ts">
    /**
     * What a reader can do with a secret shown once, the same three ways wherever the site shows one, on the results,
     * on the management page and at the end of the setup: copy it, when a single one is on screen without a copy button
     * of its own, download it, and say it is saved, since a copy pasted in a password manager is as safe as a file. The
     * download is the glowing main button while nothing is saved, unless the page has another one.
     *
     * @author Claude
     */
    import CopyButton from "./CopyButton.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";

    let {
        text = null,
        downloadLabel,
        savedLabel,
        prominent = false,
        ondownload,
        onsaved
    }: {
        text?: string | null;
        downloadLabel: string;
        savedLabel: string;
        prominent?: boolean;
        ondownload: ( event: MouseEvent ) => void;
        onsaved: ( event: MouseEvent ) => void;
    } = $props();
</script>

<div class="flex min-w-0 flex-wrap items-center gap-2 max-sm:w-full max-sm:flex-col max-sm:items-stretch">
    <Button
        class={prominent ? `gap-2 ${ GLOW_BUTTON }` : "min-h-11 gap-1.5 sm:min-h-0"}
        size={prominent ? "md" : "xs"}
        color={prominent ? "primary" : "alternative"}
        shadow={prominent}
        onclick={ondownload}
    >
        <Icon name="download" class={prominent ? "size-4" : "size-3.5"} />
        <span class="min-w-0 wrap-anywhere">{downloadLabel}</span>
    </Button>

    {#if text !== null}
        <CopyButton {text} label={m.common_copy_key()} />
    {/if}

    <Button class="min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" onclick={onsaved}>
        <Icon name="check" class="size-3.5" />
        <span class="min-w-0 wrap-anywhere">{savedLabel}</span>
    </Button>
</div>
