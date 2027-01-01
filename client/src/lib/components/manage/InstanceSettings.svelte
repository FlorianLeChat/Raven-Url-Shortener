<script lang="ts">
    /**
     * Settings tab of the administrator: the settings of the instance (see `AdminSettings`), whose first section holds
     * one switch per feature, the creation of links, the expiry dates, the webhooks and the MQTT brokers. A switch
     * saves its feature at once and says so under its own line; a refusal of the API puts it back and says why in the
     * same place. Once a feature is closed, a button opens every one again, as on a new instance: it applies at once
     * for every visitor, so it asks once more under the lead, unlike the restorations of the other sections, which wait
     * for the save. The instance is read once the tab opens, with the administrator API key, so the switches and the
     * fields never show a state the API did not give; when it cannot be read, a button tries again. A saved switch also
     * changes what the shortener offers for the rest of the visit.
     *
     * @author Claude
     */
    import { tick, onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import AdminSettings from "./AdminSettings.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Toggle from "flowbite-svelte/Toggle.svelte";
    import { updateInstance } from "#lib/api/manage.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { getInstance, keyHeaders } from "#lib/api/instance.js";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";
    import type { Instance, InstanceFeatures } from "#lib/api/types.js";
    import { DEFAULT_FEATURES, FEATURES } from "#lib/config/features.js";

    const listId = $props.id();
    const restoreId = `${ listId }-restore`;
    const questionId = `${ listId }-question`;

    let features = $state<InstanceFeatures | null>( null );
    let instance = $state.raw<Instance | null>( null );
    let saving = $state<keyof InstanceFeatures | "all" | null>( null );
    let status = $state<HTMLElement | null>( null );
    let restoration = $state<{ error: string | null } | null>( null );
    let isUnreachable = $state( false );
    let isAsking = $state( false );
    let question = $state<HTMLElement | null>( null );
    let outcome = $state<{ key: keyof InstanceFeatures; error: string | null } | null>( null );

    const canRestore = $derived( features !== null && FEATURES.some( ( { key } ) => features?.[ key ] !== DEFAULT_FEATURES[ key ] ) );

    /**
     * Reads the instance with the administrator API key.
     *
     * @author Claude
     */
    const load = async (): Promise<void> =>
    {
        isUnreachable = false;

        const result = await getInstance( keyHeaders( { kind: "admin" }, manager.key ) );

        if ( result.ok )
        {
            instance = result.data;
            features = result.data.features;
            access.apply( result.data );
        }
        else
        {
            isUnreachable = true;
        }
    };

    onMount( () =>
    {
        void load();
    } );

    /**
     * Saves the new state of a feature, or puts the switch back and says why the API refused it. A switch
     * pressed while another one is being saved goes back too: disabling it would drop the focus.
     *
     * @param key Feature switched.
     * @param enabled New state of the feature.
     * @author Claude
     */
    const save = async ( key: keyof InstanceFeatures, enabled: boolean ): Promise<void> =>
    {
        if ( features === null )
        {
            return;
        }

        if ( saving !== null )
        {
            features = { ...features, [ key ]: !enabled };

            return;
        }

        saving = key;
        outcome = null;
        restoration = null;

        const result = await updateInstance( manager.key, { [ key ]: enabled } );

        saving = null;

        if ( result.ok )
        {
            features = result.data.features;
            access.apply( result.data );
            outcome = { key, error: null };
        }
        else
        {
            features = { ...features, [ key ]: !enabled };
            outcome = { key, error: result.error === "network" ? m.common_error_network() : result.error.message };
        }
    };

    /**
     * Asks once more before opening every feature, and moves the focus to the question, since the button goes.
     *
     * @author Claude
     */
    const ask = async (): Promise<void> =>
    {
        outcome = null;
        restoration = null;
        isAsking = true;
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
        isAsking = false;
        void focusAfterUpdate( restoreId );
    };

    /**
     * Opens every feature again at once, then moves the focus to the outcome, since the question goes.
     *
     * @author Claude
     */
    const restore = async (): Promise<void> =>
    {
        if ( saving !== null )
        {
            return;
        }

        saving = "all";
        outcome = null;
        restoration = null;

        const result = await updateInstance( manager.key, DEFAULT_FEATURES );

        saving = null;
        isAsking = false;

        if ( result.ok )
        {
            features = result.data.features;
            access.apply( result.data );
            restoration = { error: null };
        }
        else
        {
            restoration = { error: result.error === "network" ? m.common_error_network() : result.error.message };
        }

        await tick();
        status?.focus( { preventScroll: true } );
    };
</script>

{#snippet restoreButton()}
    {#if canRestore && !isAsking}
        <Button
            id={restoreId}
            class="min-h-11 gap-1.5 sm:min-h-0"
            size="xs"
            color="alternative"
            onclick={ask}
        >
            <Icon name="refresh" class="size-3.5" />
            {m.manage_features_restore()}
        </Button>
    {/if}
{/snippet}

{#snippet switches( isShown: ( title: string ) => boolean )}
    <P class="max-w-reading px-5 pt-4 text-sm text-zinc-600 dark:text-zinc-400">{m.manage_instance_lead()}</P>

    {#if isAsking}
        <div
            class="flex flex-wrap items-center gap-2 px-5 pt-3 max-sm:flex-col max-sm:items-stretch"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            bind:this={question}
            {@attach onEscape( () => saving !== null || cancel() )}
        >
            <P class="w-full max-w-reading text-sm font-medium text-zinc-950 dark:text-zinc-50" id={questionId}>
                {m.manage_features_restore_question()}
            </P>

            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" disabled={saving !== null} onclick={cancel}>
                {m.common_cancel()}
            </Button>

            <ConfirmButton
                label={m.manage_features_restore()}
                icon="refresh"
                running={saving === "all"}
                onclick={() => void restore()}
            />
        </div>
    {/if}

    <div class={[ "px-5", restoration && "pt-3" ]} role="status" tabindex="-1" bind:this={status}>
        {#if restoration?.error}
            <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                {restoration.error}
            </P>
        {:else if restoration}
            <P class="flex items-start gap-1.5 text-sm text-zinc-950 dark:text-zinc-50">
                <Icon name="check" class="mt-0.5 size-3.5 shrink-0 text-primary-700 dark:text-primary-400" />
                {m.manage_features_restored()}
            </P>
        {/if}
    </div>

    {#if features}
        <ul class="divide-y divide-zinc-200 border-b border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800">
            {#each FEATURES as feature ( feature.key )}
                {const descriptionId = $derived( `${ listId }-${ feature.key }` );}
                <li class={isShown( feature.title() ) ? "flex items-start gap-4 px-5 py-4.5" : "hidden"} data-setting={feature.title()}>
                    <div class="min-w-0 flex-1 wrap-anywhere">
                        <Heading class="font-medium text-base text-inherit dark:text-inherit" tag="h4">{feature.title()}</Heading>

                        <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400" id={descriptionId}>
                            {feature.description()}
                        </P>

                        <div role="status">
                            {#if outcome?.key === feature.key && outcome.error}
                                <P class="mt-1.5 flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                                    {outcome.error}
                                </P>
                            {:else if outcome?.key === feature.key}
                                <P class="mt-1.5 flex items-start gap-1.5 text-sm text-zinc-950 dark:text-zinc-50">
                                    <Icon name="check" class="mt-0.5 size-3.5 shrink-0 text-primary-700 dark:text-primary-400" />
                                    {m.manage_setting_saved()}
                                </P>
                            {/if}
                        </div>
                    </div>

                    {#if saving === feature.key}
                        <Spinner class="mt-0.5" size="4" color="gray" />
                    {/if}

                    <Toggle
                        class="mt-0.5"
                        classes={{ span: "me-0" }}
                        bind:checked={features[ feature.key ]}
                        aria-disabled={saving !== null}
                        aria-label={feature.title()}
                        aria-describedby={descriptionId}
                        onchange={() => features && save( feature.key, features[ feature.key ] )}
                    />
                </li>
            {/each}
        </ul>
    {/if}
{/snippet}

{#if features && instance?.settings}
    <AdminSettings {instance} adminSettings={instance.settings} features={switches} featuresReset={restoreButton} />
{:else}
    <div class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
        {#if isUnreachable}
            <div class="grid justify-items-start gap-3 px-5 py-4.5">
                <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {m.common_error_network()}
                </P>

                <Button class="gap-2" size="sm" color="alternative" onclick={load}>
                    <Icon name="refresh" class="size-3.5" />
                    {m.common_retry()}
                </Button>
            </div>
        {:else}
            <P class="flex min-h-dvh items-start gap-2 px-5 py-6 text-zinc-600 dark:text-zinc-400">
                <Spinner size="4" color="gray" />
                {m.manage_settings_loading()}
            </P>
        {/if}
    </div>
{/if}
