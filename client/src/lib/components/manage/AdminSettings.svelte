<script lang="ts">
    /**
     * Settings of the instance in the Settings tab of the administrator, under its features: the settings form, started
     * from what the API answered, and a footer whose "Save the settings" button sends every group at once through
     * `PATCH /v1/instance`. The secrets left empty are kept. Once saved, the form starts again from the answer, so a
     * typed secret is cleared and its field says one is set, and the website follows the new anti-robot check and
     * analytics for the rest of the visit. The form starts from the instance the tab read when it opened, which the
     * parent reads once. A lead above it says these settings wait for the save, unlike the switches of the features
     * above, which apply at once.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { updateInstance } from "#lib/api/manage.js";
    import { access } from "#lib/state/access.svelte.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import SettingsForm from "#lib/components/instance/SettingsForm.svelte";
    import type { Instance, InstanceAdminSettings } from "#lib/api/types.js";
    import { readSecrets, readFieldErrors, toSettingsInput } from "#lib/utils/settings.js";

    let { instance, adminSettings }: { instance: Instance; adminSettings: InstanceAdminSettings } = $props();

    const readSettings = () => toSettingsInput( instance, adminSettings );
    const readSecretsSet = () => readSecrets( adminSettings );

    let settings = $state( readSettings() );
    let secrets = $state.raw( readSecretsSet() );

    let saving = $state( false );
    let saved = $state( false );
    let errors = $state<Record<string, string>>( {} );
    let error = $state<string | null>( null );

    /**
     * Sends every group of settings, then starts the form again from the answer.
     *
     * @author Claude
     */
    const save = async (): Promise<void> =>
    {
        saving = true;
        saved = false;
        errors = {};
        error = null;

        const result = await updateInstance( manager.key, settings );

        saving = false;

        if ( !result.ok )
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
            errors = result.error === "network" ? {} : readFieldErrors( result.error );

            return;
        }

        if ( result.data.settings )
        {
            settings = toSettingsInput( result.data, result.data.settings );
            secrets = readSecrets( result.data.settings );
        }

        access.apply( result.data );
        saved = true;
    };
</script>

<P class="mb-4 max-w-prose text-zinc-600 dark:text-zinc-400">{m.manage_settings_save_lead()}</P>

<SettingsForm bind:settings {secrets} {errors} {error} disabled={saving}>
    {#snippet footer()}
        <div
            class={[ "flex flex-wrap items-center justify-end gap-3 px-5 py-4", "max-sm:flex-col-reverse max-sm:items-stretch" ]}
        >
            <P class="me-auto text-sm text-zinc-950 dark:text-zinc-100" role="status">
                {#if saved}
                    <span class="inline-flex items-center gap-1.5">
                        <Icon name="check" class="size-3.5 text-primary-700 dark:text-primary-400" />
                        {m.settings_saved()}
                    </span>
                {/if}
            </P>

            <Button class="gap-2" color="primary" disabled={saving} onclick={save}>
                {#if saving}
                    <Spinner class="me-1" size="4" color="gray" />
                {/if}

                {m.settings_save()}
            </Button>
        </div>
    {/snippet}
</SettingsForm>
