<script lang="ts" generics="T">
    /**
     * Warning about an API key close to its expiration, or expired and still in its grace period, with the button that
     * replaces it. A refusal of the API shows under the text in its own words. It wears the amber of the alert showing
     * a new key, which follows it once the key is replaced.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { ManageResult } from "#lib/api/manage.js";

    let {
        title,
        text,
        label,
        run,
        ondone
    }: {
        title: string;
        text: string;
        label: string;
        run: () => Promise<ManageResult<T>>;
        ondone: ( data: T ) => void | Promise<void>;
    } = $props();

    let running = $state( false );
    let error = $state<string | null>( null );

    /**
     * Replaces the key, then hands the answer of the API to the caller.
     *
     * @author Claude
     */
    const replace = async (): Promise<void> =>
    {
        running = true;
        error = null;

        const result = await run();

        running = false;

        if ( result.ok )
        {
            await ondone( result.data );
        }
        else
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
        }
    };
</script>

<Alert class="flex items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
    {#snippet icon()}
        <Icon name="alert" class="mt-0.5 size-4.5" />
    {/snippet}

    <div class="grid flex-1 justify-items-start gap-3">
        <p class="max-w-reading">
            <strong class="block font-semibold">{title}</strong>
            {text}
        </p>

        {#if error}
            <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                <Icon name="error" class="mt-0.5 size-3.5" />
                {error}
            </P>
        {/if}

        <Button class="gap-2 max-sm:w-full" color="alternative" disabled={running} onclick={replace}>
            {#if running}
                <Spinner class="me-1" size="4" color="gray" />
            {:else}
                <Icon name="key" />
            {/if}

            {label}
        </Button>
    </div>
</Alert>
