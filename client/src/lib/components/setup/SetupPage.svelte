<script lang="ts">
    /**
     * Setup page of a new instance, walked through in three steps under the step header of the shortener: the setup
     * token printed by the server, the features to open, then the administrator API key the API issues, shown this
     * once. The token is only sent with the features, in one request: a wrong or expired token brings the operator
     * back to the first step with the message of the API, any other refusal stays under the features.
     *
     * Nothing shows but a spinner until the API answers: an API that cannot be reached leaves nothing to set up, and
     * an instance already set up has nothing to do here, so in both cases a notice takes the place of the steps (see
     * `SetupNotice`). Once the key is issued, the instance counts as set up for the rest of the visit, and the
     * guard of the layout stops sending pages here. Until the operator ticks that the key is saved, a navigation
     * to another page is cancelled and the reason shows beside the finish button: the key is never shown again.
     * Closing the tab is left to the browser, as on the results of the shortener.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { resolve } from "$app/paths";
    import * as m from "#lib/locales/messages.js";
    import SetupNotice from "./SetupNotice.svelte";
    import SetupKeyStep from "./SetupKeyStep.svelte";
    import { SETUP_STEPS } from "#lib/config/steps.js";
    import SetupTokenStep from "./SetupTokenStep.svelte";
    import { setUpInstance } from "#lib/api/instance.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { beforeNavigate, goto } from "$app/navigation";
    import type { InstanceFeatures } from "#lib/api/types.js";
    import SetupFeaturesStep from "./SetupFeaturesStep.svelte";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";

    type SetupStep = "token" | "features" | "key";

    let step = $state<SetupStep>( "token" );
    let token = $state( "" );
    let features = $state<InstanceFeatures>( { linkCreation: true, webhooks: true, mqtt: true } );
    let saving = $state( false );
    let tokenError = $state<string | null>( null );
    let featuresError = $state<string | null>( null );
    let apiKey = $state( "" );
    let saved = $state( false );
    let blocked = $state( false );

    const holdsKey = $derived( apiKey !== "" && !saved );

    const titles: Record<SetupStep, { title: () => string; lead: () => string }> = {
        token: { title: m.setup_token_title, lead: m.setup_token_lead },
        features: { title: m.setup_features_title, lead: m.setup_features_lead },
        key: { title: m.setup_key_heading, lead: m.setup_key_lead }
    };

    const isSetUp = $derived( access.initialized === true && apiKey === "" );
    const isChecking = $derived( access.initialized === null && !access.unavailable );

    onMount( () =>
    {
        void access.load();
    } );

    beforeNavigate( ( navigation ) =>
    {
        if ( holdsKey && navigation.type !== "leave" )
        {
            navigation.cancel();
            blocked = true;
        }
    } );

    /**
     * Sends the token and the features, and shows the administrator API key the API issued.
     *
     * @author Claude
     */
    const submit = async (): Promise<void> =>
    {
        saving = true;
        featuresError = null;

        const result = await setUpInstance( token.trim(), features );

        saving = false;

        if ( result.ok )
        {
            apiKey = result.data.apiKey;
            access.markSetUp( result.data.features );
            step = "key";

            return;
        }

        if ( !( "status" in result ) )
        {
            featuresError = m.common_error_network();

            return;
        }

        if ( result.status === 403 )
        {
            tokenError = result.error.message;
            step = "token";

            return;
        }

        featuresError = result.error.message;
    };

    /**
     * Leaves the setup for the home page once the key is saved.
     *
     * @author Claude
     */
    const finish = async (): Promise<void> =>
    {
        await goto( resolve( "/" ) );
    };
</script>

{#if access.unavailable}
    <SetupNotice kind="unavailable" onretry={() => void access.load()} />
{:else if isSetUp}
    <SetupNotice kind="done" />
{:else if isChecking}
    <div class="grid place-items-center py-24">
        <Spinner size="8" color="gray" aria-label={m.setup_checking()} />
    </div>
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
        <SetupTokenStep
            bind:token
            error={tokenError}
            oncontinue={() =>
            {
                tokenError = null;
                step = "features";
            }}
        />
    {:else if step === "features"}
        <SetupFeaturesStep
            bind:features
            {saving}
            error={featuresError}
            onback={() => ( step = "token" )}
            onsubmit={submit}
        />
    {:else}
        <SetupKeyStep {apiKey} bind:saved {blocked} onfinish={finish} />
    {/if}
{/if}
