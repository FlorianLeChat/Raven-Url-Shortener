<script lang="ts">
    /**
     * Settings of the instance in the Settings tab of the administrator, under its features: the settings form, started
     * from what the API answered, and a footer whose "Save the settings" button sends every group at once through
     * `PATCH /v1/instance`. The secrets left empty are kept. Once saved, the form starts again from the answer, so a
     * typed secret is cleared and its field says one is set, and the website follows the new anti-robot check and
     * analytics for the rest of the visit. The form starts from the instance the tab read when it opened, which the
     * parent reads once, unless the administrator left changes unsaved on this tab: those come back with it. The line
     * saying the settings are saved goes with the next change. A title and a lead above the form say these settings
     * wait for the save, unlike the switches of the features above, which apply at once. Once a setting changes, the
     * footer stays at the bottom of the screen while the form scrolls, since the form is several screens long, and says
     * the changes wait to be saved; it stays there to say they are. Both its buttons wait for a change, and "Discard
     * the changes" goes back to the saved settings. The mail server can be tested from its group (see TestEmail), and a
     * slug a link gave up released from the rules of the custom slugs (see ReleaseSlug).
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import TestEmail from "./TestEmail.svelte";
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
    import { readSecrets, readFieldErrors, toSettingsInput } from "#lib/utils/settings.js";
    import type { Instance, InstanceAdminSettings, InstanceSettingsInput } from "#lib/api/types.js";

    let { instance, adminSettings }: { instance: Instance; adminSettings: InstanceAdminSettings } = $props();

    const readSettings = () => toSettingsInput( instance, adminSettings );
    const readSecretsSet = () => readSecrets( adminSettings );

    let secrets = $state.raw( readSecretsSet() );

    const titleId = $props.id();

    let saving = $state( false );
    let saved = $state( false );
    let errors = $state<Record<string, string>>( {} );
    let error = $state<string | null>( null );

    const isFooterPinned = $derived( saved || manager.hasSettingsChanges );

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
     * Drops the changes and shows the saved settings again.
     *
     * @author Claude
     */
    const discard = (): void =>
    {
        if ( manager.settingsDraft !== null )
        {
            start( JSON.parse( manager.settingsDraft.saved ) as InstanceSettingsInput );
        }

        errors = {};
        error = null;
    };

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

        saving = true;
        saved = false;
        errors = {};
        error = null;

        const result = await updateInstance( manager.key, $state.snapshot( manager.settingsDraft.input ) );

        saving = false;

        if ( !result.ok )
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
            errors = result.error === "network" ? {} : readFieldErrors( result.error );

            return;
        }

        if ( result.data.settings )
        {
            start( toSettingsInput( result.data, result.data.settings ) );
            secrets = readSecrets( result.data.settings );
        }

        access.apply( result.data );
        saved = true;
    };
</script>

<Heading class="text-xl font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>{m.settings_title()}</Heading>

<P class="mt-1 mb-4 max-w-reading text-zinc-600 dark:text-zinc-400">{m.manage_settings_save_lead()}</P>

{#if manager.settingsDraft}
    <SettingsForm bind:settings={manager.settingsDraft.input} {secrets} {errors} {error} disabled={saving} labelledby={titleId}>
        {#snippet mailTest()}
            <TestEmail
                account={manager.settingsDraft?.input.smtp.username ?? ""}
                disabled={saving || manager.hasSettingsChanges}
            />
        {/snippet}

        {#snippet slugRelease()}
            <ReleaseSlug />
        {/snippet}

        {#snippet footer()}
            <div
                class={[
                    "flex flex-wrap items-center justify-end gap-3 rounded-b-xl bg-white px-5 py-4 dark:bg-zinc-900",
                    "max-sm:flex-col-reverse max-sm:items-stretch max-sm:py-3",
                    isFooterPinned && "sticky bottom-0 z-10 border-t border-zinc-200 dark:border-zinc-800"
                ]}
                data-bottom-bar={isFooterPinned ? "" : undefined}
            >
                <P class="me-auto text-sm empty:hidden text-zinc-950 dark:text-zinc-100" role="status">
                    {#if saved && !manager.hasSettingsChanges}
                        <span class="inline-flex items-center gap-1.5">
                            <Icon name="check" class="size-3.5 text-primary-700 dark:text-primary-400" />
                            {m.settings_saved()}
                        </span>
                    {:else if manager.hasSettingsChanges}
                        {m.settings_unsaved()}
                    {/if}
                </P>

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
