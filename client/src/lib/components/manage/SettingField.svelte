<script lang="ts">
    /**
     * One field of a managed link, saved on its own through `PATCH /v1/link/{identifier}`, since the API changes one
     * field a request. The API checks the value as on creation and its refusal shows under the field in its own words.
     * An optional field (the password, the expiration date, the visit limit, the reminder address) can be removed,
     * which sends an empty value. A date typed in the reader's time zone is sent as an ISO date, as the shortener does.
     * The field shows the saved value until the reader types another one, which stays while they go to another tab or
     * save another field, and leaving the page then asks first. "Save" waits for a value that differs from the saved
     * one; a typed password is cleared once saved. Removing the password opens the link to anyone, and a new slug breaks
     * every short link already shared, so both ask once more in place. Removing a value takes its button away, so the focus goes to the field. A number field binds a number,
     * or nothing once emptied, so the typed value is read as text before it is checked or sent. From 640px its buttons
     * sit in a column of one fixed width, wide enough for both of them in French, so the fields of every row of the
     * card end on the same edge. `shortcuts` adds quick values under the field, such as the durations of an expiration
     * date, which only fill it: the reader still saves. An address Google Safe Browsing suspects credits Google.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import { tick, type Snippet } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import { patchLink } from "#lib/api/manage.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import type { LinkField } from "#lib/api/types.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { isSuspectedUrl } from "#lib/utils/safe-browsing.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";
    import SafeBrowsingAdvisory from "#lib/components/ui/SafeBrowsingAdvisory.svelte";

    let {
        field,
        label,
        help,
        initial = "",
        type = "text",
        min,
        max,
        isSet = false,
        disabled = false,
        shortcuts
    }: {
        field: LinkField;
        label: string;
        help: string;
        initial?: string;
        type?: "url" | "text" | "email" | "password" | "datetime-local" | "number";
        min?: string | number;
        max?: string | number;
        isSet?: boolean;
        disabled?: boolean;
        shortcuts?: Snippet<[ ( next: string ) => void ]>;
    } = $props();

    const fieldId = $props.id();
    const removeId = `${ fieldId }-remove`;
    const questionId = `${ fieldId }-question`;
    const questionHelpId = `${ fieldId }-question-help`;
    const isRemovable = $derived( field !== "url" && field !== "slug" );
    const isMachine = $derived( field === "slug" || field === "expiresAt" || field === "maxVisits" );

    const value = $derived( manager.draftOf( field ) ?? initial );

    let confirming = $state<"removal" | "slug" | null>( null );
    let question = $state<HTMLElement | null>( null );
    let shown = $state( false );
    let saving = $state( false );
    let saved = $state( false );
    let error = $state<string | null>( null );
    let isSuspected = $state( false );

    const typed = $derived( String( value ).trim() );
    const canSave = $derived( typed !== "" && typed !== initial );

    /**
     * Sends a value of the field, the typed one or an empty one that removes it.
     *
     * @param next Value to save.
     * @author Claude
     */
    const save = async ( next: string ): Promise<void> =>
    {
        const link = manager.link;
        const isDate = type === "datetime-local" && next !== "";

        if ( link === null )
        {
            return;
        }

        saving = true;
        saved = false;
        error = null;

        const result = await patchLink( link.id, manager.key, field, isDate ? new Date( next ).toISOString() : next );

        saving = false;

        confirming = null;

        if ( result.ok )
        {
            manager.draftLink( field, initial, initial );
            manager.update( result.data );
            saved = true;

            if ( next === "" || field === "slug" )
            {
                await focusAfterUpdate( fieldId );
            }

            return;
        }

        isSuspected = result.error !== "network" && isSuspectedUrl( result.error );
        error = result.error === "network"
            ? m.common_error_network()
            : Object.values( result.error.errors ?? {} )[ 0 ]?.[ 0 ]?.message ?? result.error.message;
    };

    /**
     * Keeps the value typed, and takes the outcome of the last save away, since it no longer describes the field.
     *
     * @param next Value typed, a number in a number field, or nothing once it is emptied.
     * @author Claude
     */
    const write = ( next: string | number | null | undefined ): void =>
    {
        manager.draftLink( field, next ?? "", initial );
        confirming = null;
        saved = false;
        error = null;
    };

    /**
     * Asks once more, and moves the focus to the question.
     *
     * @param change Change to confirm.
     * @author Claude
     */
    const ask = async ( change: "removal" | "slug" ): Promise<void> =>
    {
        saved = false;
        error = null;
        confirming = change;
        await tick();
        question?.focus();
    };

    /**
     * Removes the value, or asks once more first when it is the password.
     *
     * @author Claude
     */
    const remove = async (): Promise<void> =>
    {
        if ( field !== "password" )
        {
            await save( "" );

            return;
        }

        await ask( "removal" );
    };

    /**
     * Removes the password or saves the slug once the reader confirmed it. A refusal gives the focus back to where the
     * change came from.
     *
     * @author Claude
     */
    const confirm = async (): Promise<void> =>
    {
        const isSlug = confirming === "slug";

        await save( isSlug ? typed : "" );

        if ( error )
        {
            await focusAfterUpdate( isSlug ? fieldId : removeId );
        }
    };

    /**
     * Closes the question and gives the focus back to where it came from.
     *
     * @author Claude
     */
    const cancel = (): void =>
    {
        const origin = confirming === "slug" ? fieldId : removeId;

        confirming = null;
        void focusAfterUpdate( origin );
    };

    /**
     * Saves the typed value, or asks once more first when it is a slug.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        if ( canSave )
        {
            void ( field === "slug" ? ask( "slug" ) : save( typed ) );
        }
    };
</script>

<form class="grid gap-x-4 gap-y-1.5 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_14rem] sm:items-end" onsubmit={submit}>
    <div class="min-w-0">
        <Label class="mb-1.5" for={fieldId}>{label}</Label>

        <Input
            id={fieldId}
            class={[ isMachine ? "font-mono" : "font-sans", field === "password" && "pe-10" ]}
            type={field === "password" && shown ? "text" : type}
            color={error ? "red" : "default"}
            {min}
            {max}
            {disabled}
            bind:value={() => value, write}
            autocomplete="off"
            aria-invalid={error !== null}
            aria-describedby={`${ fieldId }-help`}
        >
            {#snippet right()}
                {#if field === "password"}
                    <PasswordReveal bind:shown />
                {/if}
            {/snippet}
        </Input>
    </div>

    <div class="flex gap-2 max-sm:order-last sm:justify-end">
        {#if isRemovable && isSet && confirming === null}
            <Button id={removeId} color="alternative" disabled={disabled || saving} onclick={remove}>
                {m.manage_setting_remove()}
            </Button>
        {/if}

        <Button class="gap-2" type="submit" color="alternative" disabled={disabled || saving || !canSave || confirming === "slug"}>
            {#if saving}
                <Spinner class="me-1" size="4" color="gray" />
            {/if}

            {m.manage_setting_save()}
        </Button>
    </div>

    {#if shortcuts}
        <div class="sm:col-span-2">
            {@render shortcuts( write )}
        </div>
    {/if}

    <Helper class={[ "max-w-reading sm:col-span-2", error && "text-red-700 dark:text-red-400" ]} id={`${ fieldId }-help`} aria-live="polite">
        {#if error}
            {error}
        {:else if saved}
            <span class="inline-flex items-center gap-1.5 text-zinc-950 dark:text-zinc-100">
                <Icon name="check" class="size-3.5 text-primary-700 dark:text-primary-400" />
                {m.manage_setting_saved()}
            </span>
        {:else}
            {help}
        {/if}
    </Helper>

    {#if error && isSuspected}
        <div class="sm:col-span-2">
            <SafeBrowsingAdvisory contestable />
        </div>
    {/if}

    {#if confirming !== null}
        {@const isSlug = confirming === "slug"}
        <div
            class="order-last mt-1.5 flex flex-wrap items-center gap-2 sm:col-span-2"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            aria-describedby={questionHelpId}
            bind:this={question}
        >
            <P class="w-full text-sm text-zinc-600 dark:text-zinc-400">
                <strong class="font-medium text-zinc-950 dark:text-zinc-50" id={questionId}>
                    {isSlug ? m.manage_action_slug_question( { slug: initial } ) : m.manage_setting_password_remove_question()}
                </strong>
                <span id={questionHelpId}>{isSlug ? m.manage_setting_slug_help() : m.manage_setting_password_remove_help()}</span>
            </P>

            <Button
                class="min-h-11 sm:min-h-0"
                size="xs"
                color="alternative"
                disabled={saving}
                onclick={cancel}
            >
                {m.common_cancel()}
            </Button>

            <ConfirmButton
                label={isSlug ? m.manage_action_slug_confirm() : m.manage_setting_password_remove_confirm()}
                icon={isSlug ? "refresh" : "trash"}
                destructive={!isSlug}
                running={saving}
                onclick={() => void confirm()}
            />
        </div>
    {/if}
</form>
