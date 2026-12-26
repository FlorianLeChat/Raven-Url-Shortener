<script lang="ts">
    /**
     * One access key of the Keys tab: its name, its state, its capabilities, its dates and the origins it declares,
     * with the buttons that change or revoke it. Changing opens its capabilities and expiration day on the row itself;
     * revoking asks once more on the row, as deleting a link does, and moves the focus to the question. The key the
     * administrator is signed in with is marked "This session" and offers neither: the API refuses to change it, and
     * another administrator key does. A revoked key offers nothing either. The outcome of an action shows on the row,
     * in a region that stays mounted so screen readers announce it.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { formatApiDate } from "#lib/utils/format.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import KeyEditorFields from "./KeyEditorFields.svelte";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import type { AccessKey, ApiError } from "#lib/api/types.js";
    import { capabilityLabel } from "#lib/config/capabilities.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";
    import { revokeAccessKey, updateAccessKey, type AccessKeyInput } from "#lib/api/manage.js";

    let { accessKey, onchange }: { accessKey: AccessKey; onchange: ( accessKey: AccessKey ) => void } = $props();

    const confirmId = $props.id();
    const rowId = `${ confirmId }-row`;
    const editId = `${ confirmId }-edit`;
    const revokeId = `${ confirmId }-revoke`;

    let mode = $state<"view" | "edit" | "confirm">( "view" );
    let input = $state<AccessKeyInput>( { capabilities: [], expiresAt: "" } );
    let running = $state( false );
    let editor = $state<HTMLElement | null>( null );
    let confirmation = $state<HTMLElement | null>( null );
    let outcome = $state<{ text: string; failed: boolean } | null>( null );

    const isRevoked = $derived( accessKey.revokedAt !== null );
    const isEditable = $derived( !accessKey.current && !isRevoked );

    /**
     * Tells on the row why the API refused an action, in its own words.
     *
     * @param failure Error body of the API, or `network` when no answer came back.
     * @author Claude
     */
    const fail = ( failure: ApiError | "network" ): void =>
    {
        outcome = { text: failure === "network" ? m.common_error_network() : failure.message, failed: true };
    };

    /**
     * Opens the capabilities and the expiration day of the key on the row, filled with their current values,
     * and moves the focus to the first of them.
     *
     * @author Claude
     */
    const edit = async (): Promise<void> =>
    {
        input = { capabilities: [ ...accessKey.capabilities ], expiresAt: accessKey.expiresAt?.date.slice( 0, 10 ) ?? "" };
        outcome = null;
        mode = "edit";
        await tick();
        editor?.querySelector( "input" )?.focus();
    };

    /**
     * Saves the capabilities and the expiration day of the key.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const save = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();
        running = true;

        const result = await updateAccessKey( manager.key, accessKey.id, input );

        running = false;

        if ( result.ok )
        {
            mode = "view";
            outcome = { text: m.keys_saved(), failed: false };
            onchange( result.data );
            await focusAfterUpdate( editId );

            return;
        }

        fail( result.error );
    };

    /**
     * Asks once more on the row before revoking, and moves the focus to the question, since the button that asked
     * for it is gone.
     *
     * @author Claude
     */
    const askRevoke = async (): Promise<void> =>
    {
        outcome = null;
        mode = "confirm";
        await tick();
        confirmation?.focus();
    };

    /**
     * Revokes the key once the administrator confirmed it.
     *
     * @author Claude
     */
    const revoke = async (): Promise<void> =>
    {
        running = true;

        const result = await revokeAccessKey( manager.key, accessKey.id );

        running = false;
        mode = "view";

        if ( result.ok )
        {
            outcome = { text: m.keys_revoked_done(), failed: false };
            onchange( result.data );
            await focusAfterUpdate( rowId );

            return;
        }

        fail( result.error );
        await focusAfterUpdate( revokeId );
    };

    /**
     * Goes back to the buttons of the row, and gives the focus back to the one that was pressed.
     *
     * @param buttonId Identifier of that button.
     * @author Claude
     */
    const cancel = ( buttonId: string ): void =>
    {
        mode = "view";
        void focusAfterUpdate( buttonId );
    };
</script>

<li class="grid grid-cols-[minmax(0,1fr)] gap-3 px-4 py-4" id={rowId} tabindex="-1">
    <div class="grid grid-cols-[minmax(0,1fr)] gap-2 md:grid-cols-[minmax(0,1fr)_auto] md:items-start md:gap-4">
        <div class="min-w-0">
            <P class="flex flex-wrap items-center gap-2 font-medium text-zinc-950 dark:text-zinc-50">
                <span class="max-w-full truncate max-sm:wrap-anywhere max-sm:whitespace-normal" title={accessKey.name}>{accessKey.name}</span>

                {#if accessKey.current}
                    <Badge color="primary" rounded>{m.keys_current()}</Badge>
                {/if}

                {#if isRevoked}
                    <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.keys_state_revoked()}</Badge>
                {:else if accessKey.active}
                    <Badge color="green" rounded>{m.keys_state_active()}</Badge>
                {:else}
                    <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.keys_state_expired()}</Badge>
                {/if}
            </P>

            <P class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-zinc-600 dark:text-zinc-400">
                <span>{m.keys_created( { date: formatApiDate( accessKey.createdAt ) } )}</span>

                {#if accessKey.revokedAt}
                    <span>{m.keys_revoked_on( { date: formatApiDate( accessKey.revokedAt ) } )}</span>
                {:else if accessKey.expiresAt}
                    <span>{m.keys_expires( { date: formatApiDate( accessKey.expiresAt ) } )}</span>
                {:else}
                    <span>{m.keys_expiration_never()}</span>
                {/if}
            </P>

            {#if accessKey.capabilities.length > 0}
                <ul class="mt-2 flex flex-wrap gap-1.5" aria-label={m.keys_capabilities()}>
                    {#each accessKey.capabilities as capability ( capability )}
                        <li><Badge class={NEUTRAL_BADGE} color="gray">{capabilityLabel( capability )}</Badge></li>
                    {/each}
                </ul>
            {:else}
                <P class="mt-2 text-xs text-zinc-600 dark:text-zinc-400">{m.keys_capabilities_none()}</P>
            {/if}

            {#if accessKey.allowedOrigins.length > 0}
                <P class="mt-2 text-xs wrap-anywhere text-zinc-600 dark:text-zinc-400">
                    {m.keys_origins()}
                    <span class="font-mono">{accessKey.allowedOrigins.join( ", " )}</span>
                </P>
            {/if}

            {#if accessKey.current}
                <P class="mt-2 max-w-reading text-xs text-zinc-600 dark:text-zinc-400">{m.keys_current_help()}</P>
            {/if}

            <div role="status">
                {#if outcome}
                    <P class={[ "mt-2 flex items-start gap-1.5 text-sm", outcome.failed ? "text-red-700 dark:text-red-400" : "text-zinc-950 dark:text-zinc-50" ]}>
                        <Icon name={outcome.failed ? "error" : "check"} class="mt-0.5 size-3.5 shrink-0" />
                        {outcome.text}
                    </P>
                {/if}
            </div>
        </div>

        {#if mode === "confirm"}
            <div
                class="flex max-w-md flex-wrap items-center gap-2 md:justify-end"
                role="group"
                tabindex="-1"
                aria-labelledby={confirmId}
                bind:this={confirmation}
                {@attach onEscape( () => running || cancel( revokeId ) )}
            >
                <P class="w-full text-sm text-zinc-950 md:text-end dark:text-zinc-50" id={confirmId}>
                    <strong class="block font-medium">{m.keys_revoke_title( { name: accessKey.name } )}</strong>
                    <span class="text-zinc-600 dark:text-zinc-400">{m.keys_revoke_help()}</span>
                </P>

                <Button
                    class="min-h-11 sm:min-h-0"
                    size="xs"
                    color="alternative"
                    disabled={running}
                    onclick={() => cancel( revokeId )}
                >
                    {m.common_cancel()}
                </Button>

                <ConfirmButton
                    label={m.keys_revoke_confirm()}
                    icon="trash"
                    destructive
                    {running}
                    onclick={() => void revoke()}
                />
            </div>
        {:else if isEditable && mode === "view"}
            <div class="flex flex-wrap items-center gap-1.5">
                <Button
                    id={editId}
                    class="min-h-11 sm:min-h-0"
                    size="xs"
                    color="alternative"
                    aria-label={m.keys_edit_label( { name: accessKey.name } )}
                    onclick={edit}
                >
                    {m.keys_edit()}
                </Button>

                <Button
                    id={revokeId}
                    class={[ "min-h-11 sm:min-h-0", DANGER_BUTTON ]}
                    size="xs"
                    color="alternative"
                    aria-label={m.keys_revoke_label( { name: accessKey.name } )}
                    onclick={askRevoke}
                >
                    {m.keys_revoke()}
                </Button>
            </div>
        {/if}
    </div>

    {#if mode === "edit"}
        <form
            class="grid gap-4 rounded-lg border border-zinc-200 bg-zinc-50 p-3.5 dark:border-zinc-800 dark:bg-zinc-950/60"
            aria-label={m.keys_edit_label( { name: accessKey.name } )}
            bind:this={editor}
            onsubmit={save}
        >
            <KeyEditorFields bind:input disabled={running} />

            <div class="flex flex-wrap justify-end gap-2">
                <Button
                    size="sm"
                    color="alternative"
                    disabled={running}
                    onclick={() => cancel( editId )}
                >
                    {m.common_cancel()}
                </Button>

                <Button class="gap-1.5" size="sm" type="submit" color="primary" disabled={running}>
                    {#if running}
                        <Spinner size="4" color="gray" />
                    {/if}

                    {m.keys_save()}
                </Button>
            </div>
        </form>
    {/if}
</li>
