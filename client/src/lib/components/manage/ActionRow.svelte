<script lang="ts" generics="T">
    /**
     * One action on a managed link: its title, what it changes, and its button. An action that cannot be undone, such
     * as replacing the slug or deleting the link, asks once more in place, the button giving way to a question that
     * takes the focus, a cancel button and the confirmation (see ConfirmButton), rather than in a dialog: the reader
     * keeps the description in view while they decide. The focus then goes back to the button of the action. A refusal
     * of the API shows under the description in its own words, and a success says what changed in the same place, so
     * the reader learns the outcome beside the button they pressed. Both lines live in a region that stays mounted, so
     * screen readers announce them when their text changes. The button of a destructive action, such as deleting the
     * link, is written in red. An action may read something first to word its question (`prepare`), such as how many
     * links it reaches. A second button may stand before it (`extra`), such as the one editing what the action removes.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import { tick, type Snippet } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { IconName } from "#lib/config/icons.js";
    import type { ManageResult } from "#lib/api/manage.js";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";

    let {
        title,
        description,
        label,
        icon,
        confirmation,
        disabled = false,
        destructive = false,
        prepare,
        run,
        success,
        extra,
        ondone
    }: {
        title: string;
        description: string;
        label: string;
        icon: IconName;
        confirmation?: { question: string; label: string };
        disabled?: boolean;
        destructive?: boolean;
        prepare?: () => Promise<void>;
        run: () => Promise<ManageResult<T>>;
        success?: ( data: T ) => string;
        extra?: Snippet;
        ondone: ( data: T ) => void;
    } = $props();

    const titleId = $props.id();
    const runId = `${ titleId }-run`;
    const helpId = `${ titleId }-help`;
    const questionId = `${ titleId }-question`;

    let confirming = $state( false );
    let running = $state( false );
    let question = $state<HTMLElement | null>( null );
    let error = $state<string | null>( null );
    let done = $state<string | null>( null );

    /**
     * Asks once more in place, and moves the focus to the question, since the button pressed is gone.
     *
     * @author Claude
     */
    const ask = async (): Promise<void> =>
    {
        error = null;
        done = null;

        if ( prepare )
        {
            running = true;
            await prepare();
            running = false;
        }

        confirming = true;
        await tick();
        question?.focus();
    };

    /**
     * Runs the action, then gives the focus back to its button when a question had taken its place, or when the browser
     * dropped it because the button was disabled meanwhile.
     *
     * @author Claude
     */
    const start = async (): Promise<void> =>
    {
        const hasAsked = confirming;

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

        await tick();

        if ( hasAsked || document.activeElement === document.body )
        {
            await focusAfterUpdate( runId );
        }
    };

    /**
     * Drops the confirmation and gives the focus back to the button of the action.
     *
     * @author Claude
     */
    const cancel = (): void =>
    {
        confirming = false;
        void focusAfterUpdate( runId );
    };
</script>

<div class="grid gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center" role="group" aria-labelledby={titleId}>
    <div class="min-w-0">
        <Heading class="text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId}>{title}</Heading>

        <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400" id={helpId}>{description}</P>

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

    {#if confirming && confirmation}
        <div
            class="flex flex-wrap items-center gap-2 max-sm:flex-col max-sm:items-stretch sm:max-w-sm sm:justify-end"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            aria-describedby={helpId}
            bind:this={question}
            {@attach onEscape( () => running || cancel() )}
        >
            <P class="w-full text-sm font-medium wrap-anywhere text-zinc-950 sm:text-end dark:text-zinc-50" id={questionId}>
                {confirmation.question}
            </P>

            <Button color="alternative" disabled={running} onclick={cancel}>{m.common_cancel()}</Button>

            <ConfirmButton
                label={confirmation.label}
                size="md"
                {icon}
                {running}
                {destructive}
                onclick={() => void start()}
            />
        </div>
    {:else}
        <div class="flex gap-2 max-sm:[&>button]:flex-1">
            {@render extra?.()}

            <Button
                id={runId}
                class={destructive ? `gap-2 ${ DANGER_BUTTON }` : "gap-2"}
                color="alternative"
                disabled={disabled || running}
                onclick={confirmation ? ask : start}
            >
                {#if running}
                    <Spinner class="me-1" size="4" color="gray" />
                {:else}
                    <Icon name={icon} />
                {/if}

                {label}
            </Button>
        </div>
    {/if}
</div>
