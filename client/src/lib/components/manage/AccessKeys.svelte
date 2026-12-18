<script lang="ts">
    /**
     * Keys tab of the administrator: every access key of the instance, administrator ones included, read once the
     * tab opens, and the form creating a new one above the list. A created key shows its value this once, in the
     * amber of a secret with its copy button, until the administrator dismisses it; the list then holds it like any
     * other. The rows change and revoke the keys themselves (see AccessKeyRow).
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { onMount, tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import AccessKeyRow from "./AccessKeyRow.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import type { AccessKey } from "#lib/api/types.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import KeyEditorFields from "./KeyEditorFields.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import { createAccessKey, listAccessKeys, type AccessKeyInput } from "#lib/api/manage.js";

    const titleId = $props.id();
    const nameId = `${ titleId }-name`;

    let keys = $state<AccessKey[] | null>( null );
    let loadError = $state<string | null>( null );
    let isCreating = $state( false );
    let name = $state( "" );
    let input = $state<AccessKeyInput>( { capabilities: [], expiresAt: "" } );
    let running = $state( false );
    let createError = $state<string | null>( null );
    let created = $state<AccessKey | null>( null );
    let nameField = $state<HTMLInputElement | undefined>( undefined );

    onMount( async () =>
    {
        const result = await listAccessKeys( manager.key );

        if ( result.ok )
        {
            keys = result.data;

            return;
        }

        loadError = result.error === "network" ? m.common_error_network() : result.error.message;
    } );

    /**
     * Opens the creation form, empty, and moves the focus to its name.
     *
     * @author Claude
     */
    const openForm = async (): Promise<void> =>
    {
        name = "";
        input = { capabilities: [], expiresAt: "" };
        createError = null;
        isCreating = true;
        await tick();
        nameField?.focus();
    };

    /**
     * Creates the key and shows its value above the list.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const create = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();
        running = true;
        createError = null;

        const result = await createAccessKey( manager.key, name.trim(), input );

        running = false;

        if ( result.ok )
        {
            created = result.data;
            keys = [ ...( keys ?? [] ), { ...result.data, key: null } ];
            isCreating = false;

            return;
        }

        createError = result.error === "network" ? m.common_error_network() : result.error.message;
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

<P class="max-w-prose text-zinc-600 dark:text-zinc-400">{m.keys_lead()}</P>

{#if created?.key}
    <Alert class="mt-4 flex items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
        {#snippet icon()}
            <Icon name="alert" class="mt-0.5 size-4.5" />
        {/snippet}

        <div class="grid min-w-0 flex-1 gap-3">
            <P class="text-sm text-inherit dark:text-inherit">
                <strong class="block font-semibold">{m.keys_created_title( { name: created.name } )}</strong>
                {m.keys_created_text()}
            </P>

            <div class="flex flex-wrap items-center gap-2">
                <code class="min-w-0 flex-1 basis-72 truncate rounded-md border border-amber-300 bg-white px-3 py-2 font-mono text-sm text-zinc-950 dark:border-amber-800 dark:bg-zinc-950 dark:text-zinc-50">
                    {created.key}
                </code>

                <CopyButton text={created.key} label={m.keys_created_copy( { name: created.name } )} />

                <Button size="xs" color="light" onclick={() => ( created = null )}>{m.keys_created_dismiss()}</Button>
            </div>
        </div>
    </Alert>
{/if}

<section
    class="mt-4 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="flex items-center gap-2 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="flex items-center gap-2 font-semibold text-base text-inherit dark:text-inherit" tag="h2" id={titleId}>
            {m.keys_title()}

            {#if keys}
                <Badge class={NEUTRAL_BADGE} color="gray" rounded>{keys.length}</Badge>
            {/if}
        </Heading>

        {#if keys && !isCreating}
            <Button class="ms-auto gap-1.5" size="xs" color="alternative" onclick={openForm}>
                <Icon name="add" class="size-3.5" />
                {m.keys_new()}
            </Button>
        {/if}
    </div>

    {#if isCreating}
        <form class="grid gap-4 border-b border-zinc-200 bg-zinc-50 px-4 py-4 dark:border-zinc-800 dark:bg-zinc-950/60" onsubmit={create}>
            <div class="grid max-w-md gap-1.5">
                <Label for={nameId}>{m.keys_name()}</Label>

                <Input id={nameId} bind:value={name} bind:elementRef={nameField} disabled={running} autocomplete="off" required maxlength={100} />
            </div>

            <KeyEditorFields bind:input disabled={running} />

            <div role="status">
                {#if createError}
                    <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                        <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                        {createError}
                    </P>
                {/if}
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <Button size="sm" color="alternative" disabled={running} onclick={() => ( isCreating = false )}>{m.common_cancel()}</Button>

                <Button class="gap-1.5" size="sm" type="submit" color="primary" disabled={running || name.trim() === ""}>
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
                <AccessKeyRow {accessKey} onchange={replace} />
            {/each}
        </ul>
    {:else if loadError}
        <P class="flex items-start gap-1.5 px-4 py-4 text-sm text-red-700 dark:text-red-400" role="alert">
            <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
            {loadError}
        </P>
    {:else}
        <P class="flex items-center gap-2 px-4 py-6 text-zinc-600 dark:text-zinc-400">
            <Spinner size="4" color="gray" />
            {m.keys_loading()}
        </P>
    {/if}
</section>
