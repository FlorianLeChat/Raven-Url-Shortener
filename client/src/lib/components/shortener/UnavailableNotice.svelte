<script lang="ts">
    /**
     * Notice shown when the API did not answer, in place of the lead of the page or of the empty list of the addresses:
     * the reader learns it before they fill in the form rather than after they press the main button. They may still
     * prepare what they came for, as `text` says. "Try again" reads the instance again, the notice staying in place
     * meanwhile; once it answers, the notice goes and the field `focusId` takes the focus of the button that went with
     * it. It is neutral zinc, as the notice of a closed creation. Its page shows it while `access.isDown`, in a live
     * region that was there before it.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";

    let { text, focusId, class: className }: { text: string; focusId: string; class: string } = $props();

    const retryId = $props.id();

    /**
     * Reads the instance again.
     *
     * @author Claude
     */
    const retry = async (): Promise<void> =>
    {
        const hasAnswered = await access.retry();

        await focusAfterUpdate( hasAnswered ? focusId : retryId );
    };
</script>

<Alert class={[ "text-zinc-900 dark:text-zinc-100", className ]} role={undefined}>
    <div class="flex max-w-xl flex-wrap items-center justify-between gap-x-6 gap-y-2">
        <div class="flex min-w-0 flex-1 basis-60 items-start gap-3">
            <Icon name="alert" class="mt-0.5 size-4.5 shrink-0" />

            <P class="max-w-reading text-sm text-inherit dark:text-inherit">
                <strong class="block font-semibold">{m.addresses_unavailable_title()}</strong>
                {text}
            </P>
        </div>

        <Button id={retryId} class="min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" disabled={access.retrying} onclick={retry}>
            {#if access.retrying}
                <Spinner size="4" color="gray" />
            {:else}
                <Icon name="refresh" class="size-3.5" />
            {/if}

            {m.common_retry()}
        </Button>
    </div>
</Alert>
