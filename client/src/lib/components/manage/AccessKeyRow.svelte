<script lang="ts">
    /**
     * One access key of the Keys tab: its name, its state, its capabilities, its dates, the origins it declares and
     * the tools it is limited to, a long list folded behind their number, with the buttons that change or revoke it. Changing opens its fields on the row itself;
     * revoking asks once more on the row, as deleting a link does, and moves the focus to the question. The key the
     * administrator is signed in with is marked "This session" and can only be renamed: the API refuses any other change,
     * and another administrator key does it. A revoked key offers nothing either, and an expired one can only be revoked. The outcome of an action shows on the row,
     * in a region that stays mounted so screen readers announce it.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import KeyNameField from "./KeyNameField.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import { toolLabel } from "#lib/config/settings.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import KeyEditorFields from "./KeyEditorFields.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import type { ApiError, AccessKey, McpSettings } from "#lib/api/types.js";
    import { capabilityLabel } from "#lib/config/capabilities.js";
    import { formatNumber, formatApiDate } from "#lib/utils/format.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";
    import { QUIET_BUTTON, DANGER_BUTTON } from "#lib/config/buttons.js";
    import { revokeAccessKey, updateAccessKey, type AccessKeyInput } from "#lib/api/manage.js";

    let { accessKey, mcp, onchange }: { accessKey: AccessKey; mcp: McpSettings | null; onchange: ( accessKey: AccessKey ) => void } = $props();

    const confirmId = $props.id();
    const rowId = `${ confirmId }-row`;
    const editId = `${ confirmId }-edit`;
    const revokeId = `${ confirmId }-revoke`;
    const toolsId = `${ confirmId }-tools`;

    /**
     * Most tools the row names at once; a longer list folds behind their number.
     *
     * @author Claude
     */
    const MAX_TOOLS = 3;

    let mode = $state<"view" | "edit" | "confirm">( "view" );
    let input = $state<AccessKeyInput>( { capabilities: [], expiresAt: "", assistantTools: null } );
    let name = $state( "" );
    let nameField = $state<ReturnType<typeof KeyNameField>>();
    let fields = $state<ReturnType<typeof KeyEditorFields>>();
    let running = $state( false );
    let isListing = $state( false );
    let confirmation = $state<HTMLElement | null>( null );
    let outcome = $state<{ text: string; failed: boolean } | null>( null );

    const toolNames = $derived( accessKey.assistantTools.map( toolLabel ).join( ", " ) );
    const isRevoked = $derived( accessKey.revokedAt !== null );
    const editLabel = $derived( accessKey.current
        ? m.keys_rename_label( { name: accessKey.name } )
        : m.keys_edit_label( { name: accessKey.name } ) );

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
     * Opens the name, the capabilities, the tools and the expiration day of the key on the row, filled with their
     * current values, and moves the focus to the first of them. The key of the session shows its name alone.
     *
     * @author Claude
     */
    const edit = async (): Promise<void> =>
    {
        name = accessKey.name;
        input = {
            capabilities: [ ...accessKey.capabilities ],
            expiresAt: accessKey.expiresAt?.date.slice( 0, 10 ) ?? "",
            assistantTools: accessKey.assistantTools.length > 0 ? [ ...accessKey.assistantTools ] : null
        };
        outcome = null;
        mode = "edit";
        await tick();
        nameField?.focus();
    };

    /**
     * Saves the fields of the key, or asks for a name when it is empty, or for a tool when its limit holds none.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const save = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        if ( nameField?.refusesName() || fields?.refusesTools() )
        {
            return;
        }

        running = true;

        const result = await updateAccessKey( manager.key, accessKey.id, name.trim(), accessKey.current ? null : input );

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
            <div class="flex flex-wrap items-center gap-2">
                <Heading
                    class="w-auto max-w-full truncate text-base font-medium text-zinc-950 max-sm:wrap-anywhere max-sm:whitespace-normal dark:text-zinc-50"
                    tag="h3"
                    title={accessKey.name}
                >
                    {accessKey.name}
                </Heading>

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
            </div>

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

            {#if accessKey.assistantTools.length > MAX_TOOLS}
                <div class="mt-2 flex flex-wrap items-center gap-x-2 text-xs text-zinc-600 dark:text-zinc-400">
                    {m.keys_tools_count( { count: formatNumber( accessKey.assistantTools.length ) } )}

                    <Button
                        class={[ "min-h-11 gap-1 sm:min-h-0 sm:py-0", QUIET_BUTTON ]}
                        size="xs"
                        color="alternative"
                        aria-label={m.common_named_action( { action: isListing ? m.settings_mcp_tools_hide() : m.settings_mcp_tools_show(), name: accessKey.name } )}
                        aria-expanded={isListing}
                        aria-controls={toolsId}
                        onclick={() => ( isListing = !isListing )}
                    >
                        {isListing ? m.settings_mcp_tools_hide() : m.settings_mcp_tools_show()}
                        <Icon name={isListing ? "chevronUp" : "chevronDown"} class="size-3" />
                    </Button>
                </div>

                <P class="mt-1 max-w-reading text-xs text-zinc-600 dark:text-zinc-400" id={toolsId} hidden={!isListing}>{toolNames}</P>
            {:else if accessKey.assistantTools.length > 0}
                <P class="mt-2 max-w-reading text-xs text-zinc-600 dark:text-zinc-400">
                    {m.keys_tools()}
                    {toolNames}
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
        {:else if !isRevoked && mode === "view"}
            <div class="flex flex-wrap items-center gap-1.5">
                {#if accessKey.active}
                    <Button
                        id={editId}
                        class="min-h-11 sm:min-h-0"
                        size="xs"
                        color="alternative"
                        aria-label={editLabel}
                        onclick={edit}
                    >
                        {accessKey.current ? m.keys_rename() : m.keys_edit()}
                    </Button>
                {/if}

                {#if !accessKey.current}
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
                {/if}
            </div>
        {/if}
    </div>

    {#if mode === "edit"}
        <form
            class="grid gap-4 rounded-lg border border-zinc-200 bg-zinc-50 p-3.5 dark:border-zinc-800 dark:bg-zinc-950/60"
            aria-label={editLabel}
            onsubmit={save}
        >
            <KeyNameField bind:this={nameField} bind:name disabled={running} />

            {#if !accessKey.current}
                <KeyEditorFields bind:this={fields} bind:input {mcp} disabled={running} />
            {/if}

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
