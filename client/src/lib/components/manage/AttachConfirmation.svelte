<script lang="ts">
    /**
     * Question asked in the footer of the attachment form before a link leaves a key that manages no other: the key is
     * deleted for good with its webhook, its MQTT broker and its reminder address. It takes the focus when it appears,
     * since the button that asked it is gone.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";

    let { sending, oncancel, onconfirm }: {
        sending: boolean;
        oncancel: () => void;
        onconfirm: () => void;
    } = $props();

    const titleId = $props.id();
    const textId = `${ titleId }-text`;

    let confirmation = $state<HTMLElement | null>( null );

    onMount( () =>
    {
        confirmation?.focus();
    } );
</script>

<div
    class="grid w-full gap-3"
    role="group"
    tabindex="-1"
    aria-labelledby={titleId}
    aria-describedby={textId}
    bind:this={confirmation}
>
    <div>
        <P class="flex items-start gap-1.5 text-sm font-medium text-zinc-950 dark:text-zinc-50" id={titleId}>
            <Icon name="alert" class="mt-0.5 size-3.5 shrink-0 text-amber-700 dark:text-amber-400" />
            {m.manage_attach_last_title()}
        </P>

        <P class="mt-0.5 max-w-reading ps-5 text-sm text-zinc-600 dark:text-zinc-400" id={textId}>
            {m.manage_attach_last_text()}
        </P>
    </div>

    <div class="flex flex-wrap gap-2 max-sm:flex-col-reverse sm:justify-end">
        <Button color="alternative" disabled={sending} onclick={oncancel}>{m.common_cancel()}</Button>

        <Button class={`gap-2 ${ DANGER_BUTTON }`} color="alternative" disabled={sending} onclick={onconfirm}>
            {#if sending}
                <Spinner class="me-1" size="4" color="gray" />
            {/if}

            {m.manage_attach_confirm()}
        </Button>
    </div>
</div>
