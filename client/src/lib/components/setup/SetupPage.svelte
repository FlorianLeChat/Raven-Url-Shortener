<script lang="ts">
    /**
     * Setup page of a new instance, walked through in four steps under the step header of the shortener: the setup
     * token printed by the server, the features to open, the other settings of the instance (the address of this site
     * filled in), then the administrator API key the API issues, shown this once. The API checks the token before the
     * second step, so a wrong one is refused before anything else is filled in, then takes it with the features and the
     * settings, in one request: a token expired meanwhile brings the operator back to the first step with the message of
     * the API, any other refusal stays on the settings.
     *
     * Nothing shows but a spinner and its line until the API answers: an API that cannot be reached leaves nothing to
     * set up, and an instance already set up has nothing to do here, so in both cases a notice takes the place of the
     * steps (see `SetupNotice`). Once the key is issued, the instance counts as set up for the rest of the visit, and
     * the guard of the layout stops sending pages here. Features or settings changed and not sent yet ask before the
     * operator leaves for another page. Until the operator saved the key, a navigation to
     * another page is cancelled and the reason shows beside the finish button: the key is never shown again. Closing
     * or reloading the tab opens the dialog of the browser meanwhile, as on the results of the shortener.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import SetupNotice from "./SetupNotice.svelte";
    import SetupKeyStep from "./SetupKeyStep.svelte";
    import { SETUP_STEPS } from "#lib/config/steps.js";
    import SetupTokenStep from "./SetupTokenStep.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { beforeNavigate, goto } from "$app/navigation";
    import { readFieldErrors } from "#lib/utils/settings.js";
    import SetupFeaturesStep from "./SetupFeaturesStep.svelte";
    import SetupSettingsStep from "./SetupSettingsStep.svelte";
    import { DEFAULT_FEATURES } from "#lib/config/features.js";
    import { DEFAULT_SETTINGS } from "#lib/config/settings.js";
    import LeaveDialog from "#lib/components/ui/LeaveDialog.svelte";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";
    import { setUpInstance, checkSetupToken } from "#lib/api/instance.js";
    import type { InstanceFeatures, InstanceSettingsInput } from "#lib/api/types.js";

    const TRAILING_SLASH = /\/$/;

    type SetupStep = "token" | "features" | "settings" | "key";

    let step = $state<SetupStep>( "token" );
    let token = $state( "" );
    let features = $state<InstanceFeatures>( { ...DEFAULT_FEATURES } );
    let settings = $state<InstanceSettingsInput>( structuredClone( DEFAULT_SETTINGS ) );
    let saving = $state( false );
    let checking = $state( false );
    let tokenError = $state<string | null>( null );
    let settingsError = $state<string | null>( null );
    let settingsErrors = $state<Record<string, string>>( {} );
    let apiKey = $state( "" );
    let saved = $state( false );
    let blocked = $state( false );
    let siteUrl = $state( "" );

    let pendingLeave = $state<( () => void ) | null>( null );

    const pristine = $derived( JSON.stringify( [ DEFAULT_FEATURES, { ...DEFAULT_SETTINGS, frontendUrl: siteUrl } ] ) );
    const hasUnsent = $derived( apiKey === "" && step !== "token" && JSON.stringify( [ features, settings ] ) !== pristine );
    const holdsKey = $derived( apiKey !== "" && !saved );

    const titles: Record<SetupStep, { title: () => string; lead: () => string }> = {
        token: { title: m.setup_token_title, lead: m.setup_token_lead },
        features: { title: m.setup_features_title, lead: m.setup_features_lead },
        settings: { title: m.setup_settings_title, lead: m.setup_settings_lead },
        key: { title: m.setup_key_heading, lead: m.setup_key_lead }
    };

    const isSetUp = $derived( access.initialized === true && apiKey === "" );
    const isChecking = $derived( access.initialized === null && !access.unavailable );

    onMount( () =>
    {
        siteUrl = new URL( resolve( "/" ), location.href ).href.replace( TRAILING_SLASH, "" );
        settings.frontendUrl = siteUrl;

        void access.load();
    } );

    beforeNavigate( ( navigation ) =>
    {
        if ( holdsKey )
        {
            navigation.cancel();
            blocked = navigation.type !== "leave";
        }
    } );

    /**
     * Has the API check the token, then moves on to the features.
     *
     * @author Claude
     */
    const checkToken = async (): Promise<void> =>
    {
        checking = true;
        tokenError = null;

        const failure = await checkSetupToken( token.trim() );

        checking = false;

        if ( failure === null )
        {
            step = "features";
        }
        else
        {
            tokenError = failure === "network" ? m.common_error_network() : failure.message;
        }
    };

    /**
     * Sends the token, the features and the settings, and shows the administrator API key the API issued.
     *
     * @author Claude
     */
    const submit = async (): Promise<void> =>
    {
        saving = true;
        settingsError = null;
        settingsErrors = {};

        const result = await setUpInstance( token.trim(), features, $state.snapshot( settings ) );

        saving = false;

        if ( result.ok )
        {
            apiKey = result.data.apiKey;
            access.apply( result.data );
            step = "key";

            return;
        }

        if ( !( "status" in result ) )
        {
            settingsError = m.common_error_network();

            return;
        }

        if ( result.status === 403 )
        {
            tokenError = result.error.message;
            step = "token";

            return;
        }

        settingsError = result.error.message;
        settingsErrors = readFieldErrors( result.error );
    };

    /**
     * Leaves the setup for the management page, which the new key opens, once it is saved.
     *
     * @author Claude
     */
    const finish = async (): Promise<void> =>
    {
        await goto( resolve( "/manage" ) );
    };
</script>

<LeaveDialog
    title={m.manage_leave_changes_title()}
    text={m.manage_leave_changes_text()}
    hasUnsaved={hasUnsent}
    bind:pending={pendingLeave}
/>

{#if access.unavailable}
    <SetupNotice kind="unavailable" onretry={() => void access.load()} />
{:else if isSetUp}
    <SetupNotice kind="done" />
{:else if isChecking}
    <P class="flex items-center gap-3 text-zinc-600 dark:text-zinc-400" role="status">
        <Spinner size="5" color="gray" />
        {m.setup_checking()}
    </P>
{:else}
    {#key step}
        <StepHeader
            {step}
            keyword={m.setup_keyword()}
            tone="iris"
            title={titles[ step ].title()}
            lead={titles[ step ].lead()}
            steps={SETUP_STEPS}
        />
    {/key}

    {#if step === "token"}
        <SetupTokenStep bind:token error={tokenError} {checking} oncontinue={() => void checkToken()} />
    {:else if step === "features"}
        <SetupFeaturesStep bind:features onback={() => ( step = "token" )} oncontinue={() => ( step = "settings" )} />
    {:else if step === "settings"}
        <SetupSettingsStep
            bind:settings
            {saving}
            errors={settingsErrors}
            error={settingsError}
            onback={() => ( step = "features" )}
            onsubmit={submit}
        />
    {:else}
        <SetupKeyStep {apiKey} bind:saved {blocked} onfinish={finish} />
    {/if}
{/if}
