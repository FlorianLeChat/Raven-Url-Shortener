<script lang="ts">
    /**
     * Settings of the instance in the Settings tab of the administrator, with its features first: the settings form,
     * started from what the API answered, and a footer whose "Save the settings" button sends every group at once
     * through `PATCH /v1/instance`. The secrets left empty are kept. Once saved, the form starts again from the answer,
     * so a typed secret is cleared and its field says one is set, and the website follows the new anti-robot check and
     * analytics for the rest of the visit. The form starts from the instance the tab read when it opened, which the
     * parent reads once, unless the administrator left changes unsaved on this tab: those come back with it. The line
     * saying the settings are saved goes with the next change. A title and a lead above the form say these settings
     * wait for the save, unlike the switches of its first section, which apply at once. Once a setting changes, the
     * footer stays at the bottom of the screen while the form scrolls, since the form is several screens long, and says
     * the changes wait to be saved; it stays there to say they are. Before a change it says there is nothing to save,
     * and "Discard the changes" then goes back to the saved settings, with an "Undo" until the next change. Settings go
     * back to the defaults of a new instance by row, by section or all at once, from the button beside the title.
     * Nothing is saved then either: the footer says so, warns when a saved key or password would go, and offers an
     * "Undo" until the next change. The features, saved at once, have their own button (see InstanceSettings). The
     * footer is left out of the section of the features, which has nothing to save, unless changes wait. The mail
     * server can be tested from its group (see TestEmail), and a slug a link gave up released from the rules of the
     * custom slugs (see ReleaseSlug).
     *
     * @author Claude
     */
    import TestEmail from "./TestEmail.svelte";
    import { tick, type Snippet } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import ReleaseSlug from "./ReleaseSlug.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { updateInstance } from "#lib/api/manage.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import SettingsForm from "#lib/components/instance/SettingsForm.svelte";
    import { SETTING_ROWS, SETTINGS_SECTIONS, type SettingPath } from "#lib/config/settings.js";
    import {
        areDefaults,
        readSecrets,
        removesSecret,
        readFieldErrors,
        restoreDefaults,
        toSettingsInput
    } from "#lib/utils/settings.js";
    import type { Instance, InstanceAdminSettings, InstanceSettingsInput } from "#lib/api/types.js";

    let { instance, adminSettings, features, featuresReset }: {
        instance: Instance;
        adminSettings: InstanceAdminSettings;
        features: Snippet<[ ( title: string ) => boolean ]>;
        featuresReset: Snippet;
    } = $props();

    const readSettings = () => toSettingsInput( instance, adminSettings );
    const readSecretsSet = () => readSecrets( adminSettings );

    let secrets = $state.raw( readSecretsSet() );

    const titleId = $props.id();

    let status = $state<HTMLElement | null>( null );
    let dropped = $state.raw<InstanceSettingsInput | null>( null );
    let restored = $state.raw<{ before: InstanceSettingsInput; after: string; dropsSecret: boolean } | null>( null );
    let form = $state<ReturnType<typeof SettingsForm>>();
    let saving = $state( false );
    let saved = $state( false );
    let errors = $state<Record<string, string>>( {} );
    let error = $state<string | null>( null );

    const isFooterPinned = $derived( saved || dropped !== null || manager.hasSettingsChanges );

    const everyPath: SettingPath[] = Object.values( SETTING_ROWS ).flatMap( ( rows ) => Object.values( rows ).flat() );

    const canResetAll = $derived( manager.settingsDraft !== null && !areDefaults( manager.settingsDraft.input, secrets, everyPath ) );
    const isOnFeatures = $derived( manager.settingsSection === null || manager.settingsSection === SETTINGS_SECTIONS.features.id );
    const isJustRestored = $derived( restored !== null && JSON.stringify( manager.settingsDraft?.input ) === restored.after );

    /**
     * Starts the form from settings the API answered.
     *
     * @param input Settings the administrator edits.
     * @author Claude
     */
    const start = ( input: InstanceSettingsInput ): void =>
    {
        manager.settingsDraft = { input, saved: JSON.stringify( input ) };
    };

    if ( manager.settingsDraft === null || !manager.hasSettingsChanges )
    {
        start( readSettings() );
    }

    /**
     * Moves the focus to the line under the form, since the button pressed is disabled or gone.
     *
     * @author Claude
     */
    const focusStatus = async (): Promise<void> =>
    {
        await tick();
        status?.focus( { preventScroll: true } );
    };

    /**
     * Drops the changes and shows the saved settings again. They are kept aside until the next change, for an undo.
     *
     * @author Claude
     */
    const discard = (): void =>
    {
        if ( manager.settingsDraft !== null )
        {
            const { input, saved: before } = manager.settingsDraft;

            dropped = $state.snapshot( input );
            manager.settingsDraft = { input: JSON.parse( before ) as InstanceSettingsInput, saved: before };
        }

        saved = false;
        errors = {};
        error = null;
        void focusStatus();
    };

    /**
     * Brings the dropped changes back.
     *
     * @author Claude
     */
    const undoDiscard = (): void =>
    {
        if ( dropped !== null && manager.settingsDraft !== null )
        {
            manager.settingsDraft = { input: dropped, saved: manager.settingsDraft.saved };
        }

        dropped = null;
        void focusStatus();
    };

    /**
     * Puts settings back to the defaults of a new instance, to be saved like any other change, and keeps the former
     * ones for an undo. When that only takes back what was not saved, it is a discard.
     *
     * @param paths Paths of the settings.
     * @author Claude
     */
    const reset = ( paths: SettingPath[] ): void =>
    {
        if ( manager.settingsDraft === null )
        {
            return;
        }

        const before = $state.snapshot( manager.settingsDraft.input );
        const input = restoreDefaults( before, secrets, paths );
        const after = JSON.stringify( input );

        dropped = after === manager.settingsDraft.saved ? before : null;
        restored = { before, after, dropsSecret: removesSecret( before, input ) };
        manager.settingsDraft = { input, saved: manager.settingsDraft.saved };
        saved = false;
        errors = {};
        error = null;
        void focusStatus();
    };

    /**
     * Brings back the settings as they were before the defaults.
     *
     * @author Claude
     */
    const undoReset = (): void =>
    {
        if ( restored !== null && manager.settingsDraft !== null )
        {
            manager.settingsDraft = { input: restored.before, saved: manager.settingsDraft.saved };
        }

        restored = null;
        void focusStatus();
    };

    $effect( () =>
    {
        if ( manager.hasSettingsChanges )
        {
            dropped = null;
        }
    } );

    /**
     * Sends every group of settings, then starts the form again from the answer.
     *
     * @author Claude
     */
    const save = async (): Promise<void> =>
    {
        if ( manager.settingsDraft === null )
        {
            return;
        }

        saved = false;
        errors = {};
        error = null;

        if ( form?.refusesNumbers() )
        {
            return;
        }

        saving = true;

        const result = await updateInstance( manager.key, $state.snapshot( manager.settingsDraft.input ) );

        saving = false;

        if ( !result.ok )
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
            errors = result.error === "network" ? {} : readFieldErrors( result.error );
            void focusStatus();

            return;
        }

        if ( result.data.settings )
        {
            start( toSettingsInput( result.data, result.data.settings ) );
            secrets = readSecrets( result.data.settings );
        }

        access.apply( result.data );
        saved = true;
        void focusStatus();
    };
</script>

<div class="mb-4">
    <Heading class="text-xl font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>{m.settings_title()}</Heading>
</div>

{#if manager.settingsDraft}
    <SettingsForm
        bind:this={form}
        bind:settings={manager.settingsDraft.input}
        bind:section={manager.settingsSection}
        {secrets}
        {errors}
        {error}
        {features}
        {featuresReset}
        disabled={saving}
        labelledby={titleId}
        onreset={reset}
    >
        {#snippet mailTest()}
            <TestEmail
                account={manager.settingsDraft?.input.smtp.username ?? ""}
                disabled={saving || manager.hasSettingsChanges}
            />
        {/snippet}

        {#snippet slugRelease()}
            <ReleaseSlug />
        {/snippet}

        {#snippet footer( holdsFields: boolean )}
            <div
                class={[
                    "flex-wrap items-center justify-end gap-3 rounded-b-xl bg-white px-5 py-4 dark:bg-zinc-900",
                    "max-sm:flex-col max-sm:items-stretch max-sm:py-3",
                    holdsFields || isFooterPinned ? "flex" : "hidden",
                    isFooterPinned && "sticky bottom-0 z-10 border-t border-zinc-200 dark:border-zinc-800"
                ]}
                data-bottom-bar={isFooterPinned ? "" : undefined}
            >
                <div class="text-sm text-zinc-950 sm:min-w-48 sm:flex-1 dark:text-zinc-100" role="status" tabindex="-1" bind:this={status}>
                    {#if saved && !manager.hasSettingsChanges}
                        <span class="inline-flex items-center gap-1.5">
                            <Icon name="check" class="size-3.5 text-primary-700 dark:text-primary-400" />
                            {m.settings_saved()}
                        </span>
                    {:else if manager.hasSettingsChanges && isJustRestored}
                        <span class="flex flex-wrap items-center gap-3">
                            {restored?.dropsSecret ? m.settings_reset_done_secrets() : m.settings_reset_done()}
                            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" disabled={saving} onclick={undoReset}>{m.addresses_undo()}</Button>
                        </span>
                    {:else if manager.hasSettingsChanges}
                        {m.settings_unsaved()}
                    {:else if dropped}
                        <span class="flex flex-wrap items-center gap-3">
                            {m.settings_discarded()}
                            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={undoDiscard}>{m.addresses_undo()}</Button>
                        </span>
                    {:else}
                        <span class="text-zinc-600 dark:text-zinc-400">{m.settings_unchanged()}</span>
                    {/if}
                </div>

                {#if manager.hasSettingsChanges}
                    <Button color="alternative" disabled={saving} onclick={discard}>{m.settings_discard()}</Button>
                {/if}

                <Button class="gap-2" color="primary" disabled={saving || !manager.hasSettingsChanges} onclick={save}>
                    {#if saving}
                        <Spinner class="me-1" size="4" color="gray" />
                    {/if}

                    {m.settings_save()}
                </Button>
            </div>
        {/snippet}
    </SettingsForm>
{/if}

{#if canResetAll && !isOnFeatures}
    <div class="mt-4 flex justify-end max-sm:flex-col">
        <Button class="gap-2" size="sm" color="alternative" disabled={saving} onclick={() => reset( everyPath )}>
            <Icon name="refresh" class="size-3.5" />
            {m.settings_reset_all()}
        </Button>
    </div>
{/if}
