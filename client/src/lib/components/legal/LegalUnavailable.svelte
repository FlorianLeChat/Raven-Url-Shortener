<script lang="ts">
    /**
     * Notice shown once above a text that names who runs the site when the server did not give those facts: it says so
     * and reads them again, the notice staying in place meanwhile.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { siteLegal } from "#lib/state/site-legal.svelte.js";

    let retrying = $state( false );

    /**
     * Reads the facts again.
     *
     * @author Claude
     */
    const retry = async (): Promise<void> =>
    {
        retrying = true;
        await siteLegal.load();
        retrying = false;
    };
</script>

<div role="status">
    {#if siteLegal.unavailable || retrying}
        <Alert
            class="mt-6 flex max-w-reading items-start gap-3 border border-zinc-300 bg-zinc-50 text-zinc-900 *:last:min-w-0 *:last:flex-1 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
            role={undefined}
        >
            {#snippet icon()}
                <Icon name="alert" class="mt-0.5 size-4.5" />
            {/snippet}

            <div class="grid justify-items-start gap-3">
                <P class="text-sm text-inherit dark:text-inherit">{m.legal_unavailable()}</P>

                <Button class="min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" disabled={retrying} onclick={retry}>
                    {#if retrying}
                        <Spinner size="4" color="gray" />
                    {:else}
                        <Icon name="refresh" class="size-3.5" />
                    {/if}

                    {m.common_retry()}
                </Button>
            </div>
        </Alert>
    {/if}
</div>
