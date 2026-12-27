<script lang="ts">
    /**
     * Keys tab of the administrator: every access key of the instance, administrator ones included, read once the
     * tab opens, and the form creating a new one above the list. A created key shows its value this once, above the
     * tabs with the other keys issued during the session (see IssuedKeys), so changing tab does not lose it; the list
     * then holds it like any other. The settings of the AI assistants are read too, so the fields say which tools they
     * close; without them, the fields say nothing. The rows change and revoke the keys themselves (see AccessKeyRow). Its frame is
     * hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { onMount, tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import AccessKeyRow from "./AccessKeyRow.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import KeyEditorFields from "./KeyEditorFields.svelte";
    import { ISSUED_KEYS_ID } from "#lib/config/manage.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { getInstance, keyHeaders } from "#lib/api/instance.js";
    import type { AccessKey, McpSettings } from "#lib/api/types.js";
    import { createAccessKey, listAccessKeys, type AccessKeyInput } from "#lib/api/manage.js";

    const titleId = $props.id();
    const newId = `${ titleId }-new`;
    const nameId = `${ titleId }-name`;

    let keys = $state<AccessKey[] | null>( null );
    let mcp = $state.raw<McpSettings | null>( null );
    let loadError = $state<string | null>( null );
    let isCreating = $state( false );
    let isNameMissing = $state( false );
    let name = $state( "" );
    let input = $state<AccessKeyInput>( { capabilities: [], expiresAt: "", assistantTools: null } );
    let fields = $state<ReturnType<typeof KeyEditorFields>>();
    let running = $state( false );
    let createError = $state<string | null>( null );
    let nameField = $state<HTMLInputElement | undefined>( undefined );

    /**
     * Reads the access keys, the ones in use before the revoked and expired ones, or says why it could not.
     *
     * @author Claude
     */
    const load = async (): Promise<void> =>
    {
        loadError = null;

        const result = await listAccessKeys( manager.key );

        if ( result.ok )
        {
            keys = [ ...result.data ].sort( ( first, second ) => Number( second.active ) - Number( first.active ) );

            return;
        }

        loadError = result.error === "network" ? m.common_error_network() : result.error.message;
    };

    /**
     * Reads the settings of the AI assistants, for the tools they close.
     *
     * @author Claude
     */
    const loadAssistants = async (): Promise<void> =>
    {
        const result = await getInstance( keyHeaders( { kind: "admin" }, manager.key ) );

        mcp = result.ok ? result.data.settings?.mcp ?? null : null;
    };

    onMount( () =>
    {
        void load();
        void loadAssistants();
    } );

    /**
     * Opens the creation form, empty, and moves the focus to its name.
     *
     * @author Claude
     */
    const openForm = async (): Promise<void> =>
    {
        name = "";
        isNameMissing = false;
        input = { capabilities: [], expiresAt: "", assistantTools: null };
        createError = null;
        isCreating = true;
        await tick();
        nameField?.focus();
    };

    /**
     * Creates the key, whose value shows above the tabs and takes the focus, or asks for its holder when none is typed, or
     * for a tool when its limit holds none.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const create = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        if ( name.trim() === "" )
        {
            isNameMissing = true;
            nameField?.focus();

            return;
        }

        if ( fields?.refusesTools() )
        {
            return;
        }

        running = true;
        createError = null;

        const result = await createAccessKey( manager.key, name.trim(), input );

        running = false;

        if ( result.ok )
        {
            manager.addAccessKey( result.data );
            keys = [ ...( keys ?? [] ), { ...result.data, key: null } ];
            isCreating = false;
            await focusAfterUpdate( ISSUED_KEYS_ID );

            return;
        }

        createError = result.error === "network" ? m.common_error_network() : result.error.message;
    };

    /**
     * Closes the creation form and gives the focus back to the button that opened it.
     *
     * @author Claude
     */
    const cancel = (): void =>
    {
        isCreating = false;
        void focusAfterUpdate( newId );
    };

    /**
     * Puts the answer of the API in place of the key it changed.
     *
     * @param changed Key as the API returned it.
     * @author Claude
     */
    const replace = ( changed: AccessKey ): void =>
    {
        keys = ( keys ?? [] ).map( ( accessKey ) => ( accessKey.id === changed.id ? { ...changed, current: accessKey.current } : accessKey ) );
    };
</script>

<P class="max-w-reading text-zinc-600 dark:text-zinc-400">{m.keys_lead()}</P>

<section
    class="mt-4 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="flex items-center gap-2 font-semibold text-base text-inherit dark:text-inherit" tag="h2" id={titleId}>
            {m.keys_title()}

            {#if keys}
                <Badge class={NEUTRAL_BADGE} color="gray" rounded>{keys.length}</Badge>
            {/if}
        </Heading>

        {#if keys && !isCreating}
            <Button
                id={newId}
                class="ms-auto min-h-11 gap-1.5 sm:min-h-0"
                size="xs"
                color="alternative"
                onclick={openForm}
            >
                <Icon name="add" class="size-3.5" />
                {m.keys_new()}
            </Button>
        {/if}
    </div>

    {#if isCreating}
        <form class="grid gap-4 border-b border-zinc-200 bg-zinc-50 px-4 py-4 dark:border-zinc-800 dark:bg-zinc-950/60" onsubmit={create}>
            <div class="grid max-w-md gap-1.5">
                <Label for={nameId}>{m.keys_name()}</Label>

                <Input
                    id={nameId}
                    color={isNameMissing ? "red" : "default"}
                    bind:value={name}
                    bind:elementRef={nameField}
                    oninput={() => ( isNameMissing = false )}
                    disabled={running}
                    autocomplete="off"
                    maxlength={100}
                    aria-invalid={isNameMissing}
                    aria-describedby={`${ nameId }-help`}
                />

                <Helper class="text-red-700 empty:absolute dark:text-red-400" id={`${ nameId }-help`} role="status">
                    {isNameMissing ? m.keys_name_missing() : ""}
                </Helper>
            </div>

            <KeyEditorFields bind:this={fields} bind:input {mcp} disabled={running} />

            <div role="status">
                {#if createError}
                    <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                        <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                        {createError}
                    </P>
                {/if}
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <Button size="sm" color="alternative" disabled={running} onclick={cancel}>{m.common_cancel()}</Button>

                <Button class="gap-1.5" size="sm" type="submit" color="primary" disabled={running}>
                    {#if running}
                        <Spinner size="4" color="gray" />
                    {:else}
                        <Icon name="key" class="size-3.5" />
                    {/if}

                    {m.keys_create()}
                </Button>
            </div>
        </form>
    {/if}

    {#if keys}
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
            {#each keys as accessKey ( accessKey.id )}
                <AccessKeyRow {accessKey} {mcp} onchange={replace} />
            {/each}
        </ul>
    {:else if loadError}
        <div class="grid justify-items-start gap-3 px-4 py-4">
            <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                {loadError}
            </P>

            <Button class="gap-2" size="sm" color="alternative" onclick={load}>
                <Icon name="refresh" class="size-3.5" />
                {m.common_retry()}
            </Button>
        </div>
    {:else}
        <P class="flex min-h-dvh items-start gap-2 px-4 py-6 text-zinc-600 dark:text-zinc-400">
            <Spinner size="4" color="gray" />
            {m.keys_loading()}
        </P>
    {/if}
</section>
