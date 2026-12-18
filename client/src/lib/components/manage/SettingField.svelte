<script lang="ts">
    /**
     * One field of a managed link, saved on its own through `PATCH /v1/link/{identifier}`, since the API changes one
     * field a request. The API checks the value as on creation and its refusal shows under the field in its own
     * words. An optional field (the password, the expiration date, the visit limit, the reminder address) can be
     * removed, which sends an empty value. A date typed in the reader's time zone is sent as an ISO date, as the
     * shortener does. The field starts from the saved value and follows it when a save changes it; a typed password
     * is cleared once saved. A number field binds a number, or nothing once emptied, so the typed value is read as
     * text before it is checked or sent. From 640px its buttons sit in a column of one fixed width, wide enough for
     * both of them in French, so the fields of every row of the card end on the same edge.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { patchLink } from "#lib/api/manage.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import type { LinkField } from "#lib/api/types.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";

    let {
        field,
        label,
        help,
        initial = "",
        type = "text",
        isSet = false,
        disabled = false
    }: {
        field: LinkField;
        label: string;
        help: string;
        initial?: string;
        type?: "url" | "text" | "email" | "password" | "datetime-local" | "number";
        isSet?: boolean;
        disabled?: boolean;
    } = $props();

    const fieldId = $props.id();
    const isRemovable = $derived( field !== "url" && field !== "slug" );
    const isMachine = $derived( field === "slug" || field === "expiresAt" || field === "maxVisits" );

    let value = $derived<string | number | undefined>( initial );
    let shown = $state( false );
    let saving = $state( false );
    let saved = $state( false );
    let error = $state<string | null>( null );

    const typed = $derived( String( value ?? "" ).trim() );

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

        if ( result.ok )
        {
            manager.update( result.data );
            saved = true;
            value = field === "password" ? "" : value;

            return;
        }

        error = result.error === "network"
            ? m.common_error_network()
            : Object.values( result.error.errors ?? {} )[ 0 ]?.[ 0 ]?.message ?? result.error.message;
    };

    /**
     * Saves the typed value.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        void save( typed );
    };
</script>

<form class="grid gap-x-4 gap-y-1.5 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_14rem] sm:items-end" onsubmit={submit}>
    <div class="min-w-0">
        <Label class="mb-1.5" for={fieldId}>{label}</Label>

        <Input
            id={fieldId}
            class={[ isMachine ? "font-mono" : "font-sans", field === "password" && "pe-10" ]}
            {type}
            color={error ? "red" : "default"}
            {disabled}
            bind:value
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
        {#if isRemovable && isSet}
            <Button color="alternative" disabled={disabled || saving} onclick={() => save( "" )}>{m.manage_setting_remove()}</Button>
        {/if}

        <Button class="gap-2" type="submit" color="alternative" disabled={disabled || saving || typed === ""}>
            {#if saving}
                <Spinner class="me-1" size="4" color="gray" />
            {/if}

            {m.manage_setting_save()}
        </Button>
    </div>

    <Helper class={[ "sm:col-span-2", error && "text-red-700 dark:text-red-400" ]} id={`${ fieldId }-help`} aria-live="polite">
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
</form>
