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
     * footer stays at the bottom of the screen while the form scrolls, since the form is several screens long, and names
     * the sections whose changes wait to be saved; it stays there to say they are. Before a change it says there is nothing to save,
     * and "Discard" then goes back to the saved settings, with an "Undo" until the next change. Settings go back to the
     * defaults of a new instance by row, by section or all at once, from the button beside the title, and a security
     * level fills many of them. Nothing is saved then either: the footer says so, warns when a saved key or password would
     * go, and offers an "Undo" until the save, which leaves alone what was typed since. The reason of a refused save takes
     * the place of that line, since the end of the form may be out of view. A save that keeps some data for less time
     * asks first, in the footer. The features, saved at once, have their own button (see InstanceSettings). The
     * footer is left out of the section of the features, which has nothing to save, unless changes wait. The mail
     * server can be tested from its group (see TestEmail), and a slug a link gave up released from the rules of the
     * custom slugs (see ReleaseSlug).
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import TestEmail from "./TestEmail.svelte";
    import { tick, type Snippet } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import ReleaseSlug from "./ReleaseSlug.svelte";
    import { onEscape } from "#lib/utils/browser.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import { updateInstance } from "#lib/api/manage.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import SettingsForm from "#lib/components/instance/SettingsForm.svelte";
    import SettingsProblem from "#lib/components/instance/SettingsProblem.svelte";
    import { SETTING_ROWS, SETTINGS_SECTIONS, type SettingPath } from "#lib/config/settings.js";
    import type { Instance, InstanceAdminSettings, InstanceSettingsInput } from "#lib/api/types.js";
    import {
        areDefaults,
        readSecrets,
        removesSecret,
        readFieldErrors,
        restoreDefaults,
        toSettingsInput,
        undoChange,
        describeLosses,
        findChangedSections
    } from "#lib/utils/settings.js";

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
    const lossesId = `${ titleId }-losses`;
    const questionId = `${ titleId }-question`;

    let status = $state<HTMLElement | null>( null );
    let dropped = $state.raw<InstanceSettingsInput | null>( null );
    let restored = $state.raw<{ before: InstanceSettingsInput; after: InstanceSettingsInput; text: () => string; undo: () => string } | null>( null );
    let losses = $state( "" );
    let question = $state<HTMLElement | null>( null );
    let form = $state<ReturnType<typeof SettingsForm>>();
    let saving = $state( false );
    let saved = $state( false );
    let errors = $state<Record<string, string>>( {} );
    let error = $state<string | null>( null );

    const isFooterPinned = $derived( saved || dropped !== null || manager.hasSettingsChanges );

    const savedText = $derived( manager.settingsDraft?.saved ?? null );
    const savedInput = $derived( savedText === null ? null : JSON.parse( savedText ) as InstanceSettingsInput );

    const changedSections = $derived( manager.settingsDraft === null || savedInput === null
        ? []
        : findChangedSections( manager.settingsDraft.input, savedInput ).map( ( section ) => SETTINGS_SECTIONS[ section ] ) );

    const everyPath: SettingPath[] = Object.values( SETTING_ROWS ).flatMap( ( rows ) => Object.values( rows ).flat() );

    const canResetAll = $derived( manager.settingsDraft !== null && !areDefaults( manager.settingsDraft.input, secrets, everyPath ) );
    const isOnFeatures = $derived( manager.settingsSection === null || manager.settingsSection === SETTINGS_SECTIONS.features.id );
    const isJustRestored = $derived( restored !== null && JSON.stringify( manager.settingsDraft?.input ) === JSON.stringify( restored.after ) );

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
            restored = null;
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
        const isDiscard = JSON.stringify( input ) === manager.settingsDraft.saved;

        dropped = isDiscard ? before : null;
        restored = isDiscard
            ? null
            : {
                before,
                after: input,
                text: removesSecret( before, input ) ? m.settings_reset_done_secrets : m.settings_reset_done,
                undo: m.settings_restored_undo
            };
        manager.settingsDraft = { input, saved: manager.settingsDraft.saved };
        saved = false;
        errors = {};
        error = null;
        void focusStatus();
    };

    /**
     * Keeps the settings a security level replaced, for an undo. The focus stays on the level: the arrow keys go through
     * them.
     *
     * @param before Settings before the level.
     * @param after Settings the level filled.
     * @author Claude
     */
    const keepLevel = ( before: InstanceSettingsInput, after: InstanceSettingsInput ): void =>
    {
        restored = { before, after, text: m.settings_level_done, undo: m.settings_level_undo };
        saved = false;
    };

    /**
     * Brings back the settings the defaults or the security level replaced, and keeps what was typed since elsewhere.
     *
     * @author Claude
     */
    const undoReset = (): void =>
    {
        if ( restored !== null && manager.settingsDraft !== null )
        {
            const input = undoChange( $state.snapshot( manager.settingsDraft.input ), restored.before, restored.after );

            manager.settingsDraft = { input, saved: manager.settingsDraft.saved };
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
     * Closes the question of the save and gives the focus back to the footer.
     *
     * @author Claude
     */
    const cancelSave = (): void =>
    {
        losses = "";
        void focusStatus();
    };

    /**
     * Sends every group of settings, then starts the form again from the answer. When the save would delete data
     * or saved secrets for good, asks first, naming them.
     *
     * @param isConfirmed Whether the administrator agreed to lose that data.
     * @author Claude
     */
    const save = async ( isConfirmed = false ): Promise<void> =>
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

        losses = isConfirmed || savedInput === null ? "" : describeLosses( manager.settingsDraft.input, savedInput );

        if ( losses !== "" )
        {
            await tick();
            question?.focus( { preventScroll: true } );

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
        restored = null;
        saved = true;
        void focusStatus();
    };
</script>

<div class="mb-4 max-sm:mb-0">
    <Heading class="text-xl max-sm:sr-only font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>{m.settings_title()}</Heading>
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
        disabled={saving || losses !== ""}
        labelledby={titleId}
        changed={changedSections.map( ( { id } ) => id )}
        onreset={reset}
        onlevel={keepLevel}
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

        {#snippet footer( problem: string | null, check: Snippet, holdsFields: boolean )}
            <div
                class={[
                    "flex-wrap items-center justify-end gap-3 rounded-b-xl bg-white px-5 py-4 dark:bg-zinc-900",
                    "max-sm:gap-x-2 max-sm:gap-y-2 max-sm:py-2.5",
                    holdsFields || isFooterPinned ? "flex" : "hidden",
                    isFooterPinned && "sticky bottom-0 z-10 border-t border-zinc-200 dark:border-zinc-800"
                ]}
                data-bottom-bar={isFooterPinned ? "" : undefined}
            >
                {@render check()}

                {#if losses !== ""}
                    <div
                        class="flex w-full flex-wrap items-center justify-end gap-2 max-sm:[&>button]:grow max-sm:[&>button]:px-3"
                        role="group"
                        tabindex="-1"
                        aria-labelledby={questionId}
                        aria-describedby={lossesId}
                        bind:this={question}
                        {@attach onEscape( cancelSave )}
                    >
                        <P class="w-full text-sm text-zinc-600 dark:text-zinc-400">
                            <strong class="font-medium text-zinc-950 dark:text-zinc-50" id={questionId}>{m.settings_loss_question()}</strong>
                            <span id={lossesId}>{losses}</span>
                        </P>

                        <Button color="alternative" onclick={cancelSave}>{m.common_cancel()}</Button>

                        <ConfirmButton
                            label={m.settings_loss_confirm()}
                            size="md"
                            running={false}
                            destructive
                            onclick={() => void save( true )}
                        />
                    </div>
                {/if}

                <div
                    class="text-sm text-zinc-950 max-sm:w-full sm:min-w-48 sm:flex-1 dark:text-zinc-100"
                    hidden={losses !== ""}
                    role="status"
                    tabindex="-1"
                    bind:this={status}
                >
                    {#if problem}
                        <SettingsProblem {problem} />
                    {:else if saved && !manager.hasSettingsChanges}
                        <span class="inline-flex items-center gap-1.5">
                            <Icon name="check" class="size-3.5 text-primary-700 dark:text-primary-400" />
                            {m.settings_saved()}
                        </span>
                    {:else if manager.hasSettingsChanges && isJustRestored}
                        <span class="flex items-center gap-3 max-sm:justify-between">
                            {restored?.text()}
                            <Button class="min-h-11 shrink-0 sm:min-h-0" size="xs" color="alternative" disabled={saving} onclick={undoReset}>{m.addresses_undo()}</Button>
                        </span>
                    {:else if manager.hasSettingsChanges}
                        <span class="flex items-center gap-3 max-sm:justify-between">
                            {m.settings_unsaved( { sections: changedSections.map( ( { title } ) => title() ).join( ", " ) } )}

                            {#if restored}
                                <Button class="min-h-11 shrink-0 sm:min-h-0" size="xs" color="alternative" disabled={saving} onclick={undoReset}>{restored.undo()}</Button>
                            {/if}
                        </span>
                    {:else if dropped}
                        <span class="flex flex-wrap items-center gap-3">
                            {m.settings_discarded()}
                            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={undoDiscard}>{m.addresses_undo()}</Button>
                        </span>
                    {:else}
                        <span class="text-zinc-600 dark:text-zinc-400">{m.settings_unchanged()}</span>
                    {/if}
                </div>

                {#if losses === ""}
                    {#if manager.hasSettingsChanges && !isJustRestored}
                        <Button color="alternative" disabled={saving} onclick={discard}>{m.settings_discard()}</Button>
                    {/if}

                    <Button class="gap-2 max-sm:flex-1 max-sm:px-3" color="primary" disabled={saving || !manager.hasSettingsChanges} onclick={() => void save()}>
                        {#if saving}
                            <Spinner class="me-1" size="4" color="gray" />
                        {/if}

                        {m.settings_save()}
                    </Button>
                {/if}
            </div>
        {/snippet}
    </SettingsForm>
{/if}

{#if canResetAll && !isOnFeatures}
    <div class="mt-12 flex items-center justify-between gap-x-6 gap-y-3 border-t border-zinc-200 pt-6 max-sm:flex-col max-sm:items-stretch dark:border-zinc-800">
        <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.settings_reset_all_help()}</P>

        <Button class="shrink-0 gap-2" size="sm" color="alternative" disabled={saving || losses !== ""} onclick={() => reset( everyPath )}>
            <Icon name="refresh" class="size-3.5" />
            {m.settings_reset_all()}
        </Button>
    </div>
{/if}
