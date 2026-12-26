<script lang="ts">
    /**
     * Release of a slug that a deleted or renamed link gave up, under the rules of the custom slugs: the slug and the
     * button that lets the links take it again. It applies at once, unlike the settings around it, which the line under
     * the field says, and an old short link may then lead elsewhere, so it asks once more in place. The outcome takes the place of that line, in the words of the API when no link gave up the slug.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import { releaseSlug } from "#lib/api/manage.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;
    const questionId = `${ fieldId }-question`;

    let slug = $state( "" );
    let running = $state( false );
    let isAsking = $state( false );
    let question = $state<HTMLElement | null>( null );
    let outcome = $state<{ text: string; failed: boolean } | null>( null );

    /**
     * Asks once more and moves the focus to the question, or asks for a slug when none is typed.
     *
     * @author Claude
     */
    const ask = async (): Promise<void> =>
    {
        if ( slug.trim() === "" )
        {
            outcome = { text: m.settings_release_missing(), failed: true };
            document.getElementById( fieldId )?.focus();

            return;
        }

        outcome = null;
        isAsking = true;
        await tick();
        question?.focus();
    };

    /**
     * Closes the question and gives the focus back to the field.
     *
     * @author Claude
     */
    const close = (): void =>
    {
        isAsking = false;
        void focusAfterUpdate( fieldId );
    };

    /**
     * Has the API release the slug, then empties the field once it did.
     *
     * @author Claude
     */
    const release = async (): Promise<void> =>
    {
        const released = slug.trim();

        running = true;

        const result = await releaseSlug( manager.key, released );

        running = false;
        close();

        if ( result.ok )
        {
            slug = "";
            outcome = { text: m.settings_release_done( { slug: released } ), failed: false };

            return;
        }

        const text = result.error === "network"
            ? m.common_error_network()
            : result.error.errors?.slug?.[ 0 ]?.message ?? result.error.message;

        outcome = { text, failed: true };
    };
</script>

<div class="grid gap-x-3 gap-y-1.5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end" role="group" aria-label={m.settings_release_title()}>
    <div class="min-w-0">
        <Label class="mb-1.5" for={fieldId}>{m.settings_release_slug()}</Label>

        <Input
            id={fieldId}
            class="font-mono"
            color={outcome?.failed ? "red" : "default"}
            bind:value={slug}
            disabled={isAsking}
            maxlength={50}
            autocapitalize="none"
            autocomplete="off"
            spellcheck={false}
            aria-invalid={outcome?.failed ?? false}
            aria-describedby={helpId}
        />
    </div>

    <Button class="gap-2 max-sm:order-last max-sm:mt-1.5" color="alternative" disabled={isAsking} onclick={ask}>
        {m.settings_release_run()}
    </Button>

    <Helper class={[ "max-w-reading sm:col-span-2", outcome?.failed ? HELPER_TONE.error : HELPER_TONE.help ]} id={helpId} role="status">
        {#if outcome && !outcome.failed}
            <span class="inline-flex items-center gap-1.5 text-zinc-950 dark:text-zinc-100">
                <Icon name="check" class="size-3.5 text-primary-700 dark:text-primary-400" />
                {outcome.text}
            </span>
        {:else}
            {outcome?.text ?? m.settings_release_help()}
        {/if}
    </Helper>

    {#if isAsking}
        <div
            class="order-last flex flex-wrap items-center gap-2 sm:col-span-2"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            bind:this={question}
            {@attach onEscape( () => running || close() )}
        >
            <P class="w-full text-sm font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50" id={questionId}>
                {m.settings_release_question( { slug: slug.trim() } )}
            </P>

            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" disabled={running} onclick={close}>{m.common_cancel()}</Button>

            <ConfirmButton label={m.settings_release_confirm()} icon="check" {running} onclick={() => void release()} />
        </div>
    {/if}
</div>
