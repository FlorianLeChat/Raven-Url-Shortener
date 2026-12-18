<script lang="ts">
    /**
     * One access key of the Keys tab: its name, its state, its capabilities and its dates, with the buttons that change
     * or revoke it. Changing opens its capabilities and expiration day on the row itself; revoking asks once more on
     * the row, as deleting a link does, and moves the focus to the question. The key the administrator is signed in
     * with is marked "In use" and offers neither: the API refuses to change it, and another administrator key does.
     * A revoked key offers nothing either. The outcome of an action shows on the row, in a region that stays
     * mounted so screen readers announce it.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { formatApiDate } from "#lib/utils/format.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import KeyEditorFields from "./KeyEditorFields.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import type { AccessKey, ApiError } from "#lib/api/types.js";
    import { capabilityLabel } from "#lib/config/capabilities.js";
    import { revokeAccessKey, updateAccessKey, type AccessKeyInput } from "#lib/api/manage.js";

    let { accessKey, onchange }: { accessKey: AccessKey; onchange: ( accessKey: AccessKey ) => void } = $props();

    const confirmId = $props.id();

    let mode = $state<"view" | "edit" | "confirm">( "view" );
    let input = $state<AccessKeyInput>( { capabilities: [], expiresAt: "" } );
    let running = $state( false );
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
     * Opens the capabilities and the expiration day of the key on the row, filled with their current values.
     *
     * @author Claude
     */
    const edit = (): void =>
    {
        input = { capabilities: [ ...accessKey.capabilities ], expiresAt: accessKey.expiresAt?.date.slice( 0, 10 ) ?? "" };
        outcome = null;
        mode = "edit";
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

            return;
        }

        fail( result.error );
    };
</script>

<li class="grid gap-3 px-4 py-4">
    <div class="grid gap-2 md:grid-cols-[minmax(0,1fr)_auto] md:items-start md:gap-4">
        <div class="min-w-0">
            <P class="flex flex-wrap items-center gap-2 font-medium text-zinc-950 dark:text-zinc-50">
                <span class="truncate">{accessKey.name}</span>

                {#if accessKey.current}
                    <Badge color="primary" rounded>{m.keys_current()}</Badge>
                {/if}

                {#if isRevoked}
                    <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.keys_state_revoked()}</Badge>
                {:else if accessKey.active}
                    <Badge color="green" rounded>{m.common_active()}</Badge>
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

            {#if accessKey.current}
                <P class="mt-2 max-w-prose text-xs text-zinc-600 dark:text-zinc-400">{m.keys_current_help()}</P>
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
            >
                <P class="w-full text-sm text-zinc-950 md:text-end dark:text-zinc-50" id={confirmId}>
                    <strong class="block font-medium">{m.keys_revoke_title( { name: accessKey.name } )}</strong>
                    <span class="text-zinc-600 dark:text-zinc-400">{m.keys_revoke_help()}</span>
                </P>

                <Button size="xs" color="alternative" disabled={running} onclick={() => ( mode = "view" )}>{m.common_cancel()}</Button>

                <Button class={`gap-1.5 ${ DANGER_BUTTON }`} size="xs" color="alternative" disabled={running} onclick={revoke}>
                    {#if running}
                        <Spinner size="4" color="gray" />
                    {:else}
                        <Icon name="trash" class="size-3.5" />
                    {/if}

                    {m.keys_revoke_confirm()}
                </Button>
            </div>
        {:else if isEditable && mode === "view"}
            <div class="flex items-center gap-1.5">
                <Button size="xs" color="alternative" aria-label={m.keys_edit_label( { name: accessKey.name } )} onclick={edit}>
                    {m.keys_edit()}
                </Button>

                <Button size="xs" color="alternative" aria-label={m.keys_revoke_label( { name: accessKey.name } )} onclick={askRevoke}>
                    {m.keys_revoke()}
                </Button>
            </div>
        {/if}
    </div>

    {#if mode === "edit"}
        <form
            class="grid gap-4 rounded-lg border border-zinc-200 bg-zinc-50 p-3.5 dark:border-zinc-800 dark:bg-zinc-950/60"
            aria-label={m.keys_edit_label( { name: accessKey.name } )}
            onsubmit={save}
        >
            <KeyEditorFields bind:input disabled={running} />

            <div class="flex flex-wrap justify-end gap-2">
                <Button size="sm" color="alternative" disabled={running} onclick={() => ( mode = "view" )}>{m.common_cancel()}</Button>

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
