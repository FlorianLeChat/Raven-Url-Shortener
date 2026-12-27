<script lang="ts">
    /**
     * Third step of the setup page: the settings form of the administrator, at the defaults of a new instance with the
     * address of this site filled in, then the button that sends the setup with the features. Nothing is saved before
     * that button. A refusal of the API other than a wrong token turns the field it names red, or says why above the
     * footer.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import SettingsForm from "#lib/components/instance/SettingsForm.svelte";
    import SettingsProblem from "#lib/components/instance/SettingsProblem.svelte";

    let {
        settings = $bindable(),
        saving,
        errors,
        error,
        onback,
        onsubmit
    }: {
        settings: InstanceSettingsInput;
        saving: boolean;
        errors: Record<string, string>;
        error: string | null;
        onback: () => void;
        onsubmit: () => void;
    } = $props();

    const NO_SECRETS = { privateApiKey: false, safeBrowsingKey: false, smtpPassword: false, webhookSecret: false, mqttPassword: false };

    let form = $state<ReturnType<typeof SettingsForm>>();

    /**
     * Sends the setup, unless a number is out of its range.
     *
     * @author Claude
     */
    const submit = (): void =>
    {
        if ( !form?.refusesNumbers() )
        {
            onsubmit();
        }
    };
</script>

<SettingsForm bind:this={form} bind:settings secrets={NO_SECRETS} {errors} {error} disabled={saving}>
    {#snippet footer( problem: string | null, check: Snippet )}
        <div class="flex flex-wrap justify-between gap-2 px-5 py-4 max-sm:flex-col-reverse">
            {@render check()}

            <div class="w-full not-empty:mb-1 max-sm:order-last" role="status">
                {#if problem}
                    <SettingsProblem {problem} />
                {/if}
            </div>

            <Button class="gap-2" color="alternative" disabled={saving} onclick={onback}>
                <Icon name="back" />
                {m.setup_back()}
            </Button>

            <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow disabled={saving} onclick={submit}>
                {#if saving}
                    <Spinner class="me-1" size="4" color="gray" />
                {:else}
                    <Icon name="key" />
                {/if}

                {m.setup_submit()}
            </Button>
        </div>
    {/snippet}
</SettingsForm>
