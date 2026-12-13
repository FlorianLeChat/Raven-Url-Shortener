<script lang="ts" generics="T">
    /**
     * One action on a managed link: its title, what it changes, and its button. An action that cannot be undone,
     * such as replacing the slug or deleting the link, asks once more in place, the button giving way to a
     * confirmation and a cancel button, rather than in a dialog: the reader keeps the description in view while they
     * decide. A refusal of the API shows under the description in its own words, and a success says what changed in the
     * same place, so the reader learns the outcome beside the button they pressed. Both lines live in a region that
     * stays mounted, so screen readers announce them when their text changes. The button of a destructive action, such
     * as deleting the link, is written in red.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { IconName } from "#lib/config/icons.js";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import type { ManageResult } from "#lib/api/manage.js";

    let {
        title,
        description,
        label,
        icon,
        confirmation,
        disabled = false,
        destructive = false,
        run,
        success,
        ondone
    }: {
        title: string;
        description: string;
        label: string;
        icon: IconName;
        confirmation?: string;
        disabled?: boolean;
        destructive?: boolean;
        run: () => Promise<ManageResult<T>>;
        success?: ( data: T ) => string;
        ondone: ( data: T ) => void;
    } = $props();

    const titleId = $props.id();

    let confirming = $state( false );
    let running = $state( false );
    let error = $state<string | null>( null );
    let done = $state<string | null>( null );

    /**
     * Runs the action, or asks for the confirmation first when the action needs one.
     *
     * @author Claude
     */
    const start = async (): Promise<void> =>
    {
        if ( confirmation !== undefined && !confirming )
        {
            confirming = true;

            return;
        }

        running = true;
        error = null;
        done = null;

        const result = await run();

        running = false;
        confirming = false;

        if ( result.ok )
        {
            done = success?.( result.data ) ?? null;
            ondone( result.data );
        }
        else
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
        }
    };
</script>

<div class="grid gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center" role="group" aria-labelledby={titleId}>
    <div class="min-w-0">
        <Heading class="text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId}>{title}</Heading>

        <P class="mt-0.5 max-w-prose text-sm text-zinc-600 dark:text-zinc-400">{description}</P>

        <div role="status">
            {#if error}
                <P class="mt-1.5 flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {error}
                </P>
            {:else if done}
                <P class="mt-1.5 flex items-start gap-1.5 text-sm text-zinc-950 dark:text-zinc-50">
                    <Icon name="check" class="mt-0.5 size-3.5 shrink-0 text-primary-700 dark:text-primary-400" />
                    {done}
                </P>
            {/if}
        </div>
    </div>

    <div class="flex flex-wrap gap-2 max-sm:flex-col-reverse sm:justify-end">
        {#if confirming}
            <Button color="alternative" disabled={running} onclick={() => ( confirming = false )}>{m.common_cancel()}</Button>
        {/if}

        <Button class={destructive ? `gap-2 ${ DANGER_BUTTON }` : "gap-2"} color="alternative" disabled={disabled || running} onclick={start}>
            {#if running}
                <Spinner class="me-1" size="4" color="gray" />
            {:else}
                <Icon name={icon} />
            {/if}

            {confirming && confirmation ? confirmation : label}
        </Button>
    </div>
</div>
