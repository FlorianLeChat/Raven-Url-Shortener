<script lang="ts" generics="T">
    /**
     * Warning about an API key close to its expiration, or expired and still in its grace period, with the button that
     * replaces it. A `compact` alert keeps the title and the button on one row, for a reader who has already seen the
     * text. With `prepare`, which words the question, the
     * button asks once more in place: every link of the key loses the old one at once. A key already expired is replaced
     * without a question, since it opens nothing any more. A refusal of the API shows under the text in its own words.
     * While the API refuses every change of the link, `locked` tells why under the text and the button is disabled. It wears the amber of the alert showing a new
     * key, which follows it once the key is replaced.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { ManageResult } from "#lib/api/manage.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";

    let {
        title,
        text,
        label,
        compact = false,
        locked = null,
        prepare,
        run,
        ondone
    }: {
        title: string;
        text: string;
        label: string;
        compact?: boolean;
        locked?: string | null;
        prepare?: () => Promise<string>;
        run: () => Promise<ManageResult<T>>;
        ondone: ( data: T ) => void | Promise<void>;
    } = $props();

    const runId = $props.id();
    const lockId = `${ runId }-lock`;
    const questionId = `${ runId }-question`;

    let running = $state( false );
    let error = $state<string | null>( null );
    let asked = $state<string | null>( null );
    let question = $state<HTMLElement | null>( null );

    /**
     * Asks once more in place and moves the focus to the question, or replaces the key at once without one.
     *
     * @author Claude
     */
    const start = async (): Promise<void> =>
    {
        if ( prepare === undefined )
        {
            await replace();

            return;
        }

        running = true;
        error = null;
        asked = await prepare();
        running = false;
        await tick();
        question?.focus();
    };

    /**
     * Drops the question and gives the focus back to the button that asked it.
     *
     * @author Claude
     */
    const cancel = (): void =>
    {
        asked = null;
        void focusAfterUpdate( runId );
    };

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
        asked = null;

        if ( result.ok )
        {
            await ondone( result.data );
        }
        else
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
            await focusAfterUpdate( runId );
        }
    };
</script>

<Alert class="flex items-start gap-3 border *:last:min-w-0 *:last:flex-1 border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
    {#snippet icon()}
        <Icon name="alert" class="mt-0.5 size-4.5" />
    {/snippet}

    <div
        class={[
            "grid grid-cols-[minmax(0,1fr)] justify-items-start gap-3",
            compact && "sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
        ]}
    >
        <p class="max-w-reading">
            <strong class="block font-semibold">{title}</strong>
            {compact ? "" : text}
        </p>

        {#if locked !== null}
            <p class="max-w-reading font-medium" id={lockId}>{locked}</p>
        {/if}

        {#if error}
            <P class={[ "flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400", compact && "sm:order-last sm:col-span-2" ]} role="alert">
                <Icon name="error" class="mt-0.5 size-3.5" />
                {error}
            </P>
        {/if}

        {#if asked === null}
            <Button
                id={runId}
                class="gap-2 max-sm:w-full"
                size={compact ? "sm" : "md"}
                color="alternative"
                disabled={running || locked !== null}
                aria-describedby={locked === null ? undefined : lockId}
                onclick={start}
            >
                {#if running}
                    <Spinner class="me-1" size="4" color="gray" />
                {:else}
                    <Icon name="key" />
                {/if}

                {label}
            </Button>
        {:else}
            <div
                class="flex w-full flex-wrap items-center gap-2 max-sm:flex-col max-sm:items-stretch sm:col-span-full"
                role="group"
                tabindex="-1"
                aria-labelledby={questionId}
                bind:this={question}
                {@attach onEscape( () => running || cancel() )}
            >
                <p class="w-full max-w-reading font-medium wrap-anywhere" id={questionId}>{asked}</p>

                <Button size="sm" color="alternative" disabled={running} onclick={cancel}>{m.common_cancel()}</Button>

                <ConfirmButton
                    label={m.manage_action_key_confirm()}
                    icon="key"
                    size="sm"
                    {running}
                    onclick={() => void replace()}
                />
            </div>
        {/if}
    </div>
</Alert>
