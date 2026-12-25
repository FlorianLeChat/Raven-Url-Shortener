<script lang="ts">
    /**
     * Summary of the options turned on beside the form, or a line saying the links have none, with the button creating
     * the links. It stays in view while the options scroll on wide screens. The key entry, which takes an administrator
     * API key or an access key (see `SummaryKey`), closes the card, since few readers hold a key. While the creation of
     * links is closed when the step opens, it comes before the consent instead, since nothing goes on without it. The
     * button waits for the acceptance of the legal documents, asked just above it so the reader agrees at the moment
     * they create the links. An option turned on and not filled in is listed as "To complete", and a button under the
     * reason leads to its field, unfolding the advanced options when it is one of them. What the button waits for,
     * options to fix or the consent, given for the first time or again after the documents changed, sits right under it
     * and describes it, so a screen reader hears why it is disabled. The note on the anti-robot check shows only when
     * the check is enabled and the key applied in the summary does not lift it, as the ALTCHA line of the footer does.
     * Links created without their management can never be changed by the reader, so the summary says so above the
     * consent while the option is off, with a button turning it on. The line under the main button turns red for a
     * value typed wrong or a full key, and stays muted for an option still to fill in. With the management on, a row
     * says which key manages the links, unless a single link gets its own. While the administrator has closed the
     * creation of links, the button waits for their key. On a narrow screen, where the summary comes after every
     * option, a bar pinned to the bottom leads to it. Its frame is hand-written: the Flowbite card always renders a
     * `<div>`, and this one is an `<aside>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import SummaryKey from "./SummaryKey.svelte";
    import * as m from "#lib/locales/messages.js";
    import SummaryJump from "./SummaryJump.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { celebrate } from "#lib/utils/celebrate.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import { consent } from "#lib/state/consent.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import LegalConsent from "#lib/components/legal/LegalConsent.svelte";
    import { recordResults, backToAddresses } from "#lib/utils/history.js";
    import { isSingular, formatNumber, formatLocalDateTime } from "#lib/utils/format.js";

    const titleId = $props.id();

    const leadsWithKey = !access.canCreate;

    let summary = $state<HTMLElement>();

    /**
     * Describes the events a destination receives: every event when none is checked.
     *
     * @param selected Number of checked events.
     */
    const describeEvents = ( selected: number ): string =>
    {
        if ( selected === 0 )
        {
            return m.summary_events_all();
        }

        return isSingular( selected ) ? m.summary_events_one( { count: selected } ) : m.summary_events_other( { count: selected } );
    };

    const options = $derived( shortener.options );
    const count = $derived( shortener.rows.length );
    const canCreate = $derived( access.canCreate && shortener.canSubmit && consent.accepted && !shortener.submitting );
    const showsCaptcha = $derived( access.captchaEnabled && !access.skipsCaptcha );

    /**
     * Value of an option in the summary: nothing while it is off, and what is left to do while its fields hold a
     * problem.
     *
     * @param isOn Whether the option is turned on.
     * @param problem Problem of its fields.
     * @param describe Describes the option once it is filled in.
     */
    const describeOption = ( isOn: boolean, problem: string | null, describe: () => string ): string | null =>
    {
        if ( !isOn )
        {
            return null;
        }

        return problem === null ? describe() : m.summary_to_complete();
    };

    const problems = $derived( [
        { label: m.common_password(), field: options.passwordProblem === "mismatch" ? "password-confirmation" : "password", problem: options.passwordProblem, isEmpty: options.password === "" },
        { label: m.options_expiration_title(), field: "expires-at", problem: options.expirationProblem, isEmpty: options.expirationProblem === "missing" },
        { label: m.common_visit_limit(), field: "max-visits", problem: options.maxVisitsProblem, isEmpty: false },
        { label: m.manage_setting_reminder(), field: "reminder-email", problem: options.reminderProblem, isEmpty: options.reminderEmail.trim() === "" },
        { label: m.options_webhook_title(), field: "webhook-url", problem: options.webhookProblem, isEmpty: options.webhookUrl.trim() === "" },
        {
            label: m.options_mqtt_title(),
            field: options.mqttProblem === "topic" ? "mqtt-topic" : "mqtt-url",
            problem: options.mqttProblem,
            isEmpty: ( options.mqttProblem === "topic" ? options.mqttTopic : options.mqttUrl ).trim() === ""
        }
    ].filter( ( { problem } ) => problem !== null ) );

    /**
     * Brings the reader to the field an option waits for, unfolding the advanced options when it is one of theirs.
     *
     * @param field Identifier of the field.
     * @author Claude
     */
    const goToField = ( field: string ): void =>
    {
        if ( options.webhookProblem !== null || options.mqttProblem !== null )
        {
            options.showsAdvanced = true;
        }

        void focusAfterUpdate( field );
    };

    /**
     * Turns the link management on from the summary and moves the focus to its title, since the button goes with the
     * warning.
     *
     * @author Claude
     */
    const turnOnManagement = (): void =>
    {
        options.apiManagement = true;
        void focusAfterUpdate( titleId );
    };

    const describeVisitLimit = (): string =>
    {
        const count = formatNumber( options.maxVisits );

        return options.maxVisitsAction === "expire"
            ? m.summary_max_visits_expire( { count } )
            : m.summary_max_visits_delete( { count } );
    };

    const apiManagement = $derived( options.reminderActive ? m.summary_api_reminder() : m.common_yes() );

    const managementKey = $derived.by( () =>
    {
        if ( !options.apiManagement )
        {
            return null;
        }

        if ( shortener.keyChoice === "existing" )
        {
            return options.existingKey === null ? m.summary_management_key_unchecked() : m.summary_management_key_existing();
        }

        if ( isSingular( count ) )
        {
            return null;
        }

        return shortener.keyChoice === "shared" ? m.summary_management_key_shared() : m.summary_management_key_each();
    } );

    const rows = $derived( [
        { label: m.common_password(), value: describeOption( options.passwordEnabled, options.passwordProblem, m.common_yes ) },
        {
            label: m.options_expiration_title(),
            value: describeOption( options.expirationActive, options.expirationProblem, () => formatLocalDateTime( options.expiresAt ) )
        },
        { label: m.common_visit_limit(), value: describeOption( options.maxVisitsEnabled, options.maxVisitsProblem, describeVisitLimit ) },
        { label: m.options_api_title(), value: describeOption( options.apiManagement, options.reminderProblem, () => apiManagement ) },
        { label: m.results_api_key(), value: managementKey },
        {
            label: m.options_webhook_title(),
            value: describeOption( options.webhookActive, options.webhookProblem, () => describeEvents( options.webhookEvents.length ) )
        },
        {
            label: m.options_mqtt_title(),
            value: describeOption( options.mqttActive, options.mqttProblem, () => describeEvents( options.mqttEvents.length ) )
        }
    ].filter( ( row ) => row.value !== null ) );

    /**
     * Creates the links and, when every one was created, throws confetti from the button that was pressed. Links
     * carrying secrets shown once wait for their download instead, which the results celebrate. The button leaves the
     * page with the step, so its box is read before the submission.
     *
     * @param event Click on the create button.
     * @author Claude
     */
    const create = async ( event: MouseEvent ): Promise<void> =>
    {
        const origin = ( event.currentTarget as HTMLElement ).getBoundingClientRect();

        await shortener.submit();
        recordResults();

        if ( shortener.hasCreatedAll && !shortener.hasUnsavedSecrets )
        {
            await celebrate( origin );
        }
    };

    const blockerId = `${ titleId }-blocker`;
    const createId = `${ titleId }-create`;

    const hasWrongValue = $derived( problems.some( ( { isEmpty } ) => !isEmpty ) );
    const isMistake = $derived( access.canCreate && ( hasWrongValue || shortener.keyProblem === "full" ) );

    const blocker = $derived.by( () =>
    {
        if ( !access.canCreate )
        {
            return m.summary_closed();
        }

        if ( !options.isValid )
        {
            return m.summary_invalid();
        }

        if ( shortener.keyProblem !== null )
        {
            return shortener.keyProblem === "missing" ? m.summary_key_unchecked() : m.summary_key_full();
        }

        if ( consent.accepted )
        {
            return null;
        }

        return consent.outdated ? m.summary_consent_updated() : m.summary_consent_required();
    } );

    const createLabel = $derived(
        isSingular( count ) ? m.summary_create_one( { count } ) : m.summary_create_other( { count } )
    );
</script>

<aside
    class="scroll-mt-20 rounded-xl border border-zinc-200 bg-white shadow-xs lg:sticky lg:top-20 dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
    bind:this={summary}
>
    <div class="border-b border-zinc-200 px-4 pt-4 pb-3 dark:border-zinc-800">
        <Heading class="font-semibold text-base text-inherit dark:text-inherit" tag="h2" id={titleId} tabindex={-1}>{m.summary_title()}</Heading>

        <P class="text-sm text-zinc-600 dark:text-zinc-400">
            {isSingular( count ) ? m.summary_lead_one( { count } ) : m.summary_lead_other( { count } )}
        </P>
    </div>

    {#if rows.length > 0}
        <dl class="px-4 py-1 text-sm">
            {#each rows as row ( row.label )}
                <div class="flex justify-between gap-3 border-b border-zinc-200 py-2.5 last:border-b-0 dark:border-zinc-800">
                    <dt class="text-zinc-600 dark:text-zinc-400">{row.label}</dt>
                    <dd class="text-end font-medium">{row.value}</dd>
                </div>
            {/each}
        </dl>
    {:else}
        <P class="px-4 py-3 text-sm text-zinc-600 dark:text-zinc-400">{m.summary_none()}</P>
    {/if}

    {#if leadsWithKey}
        <SummaryKey />
    {/if}

    <div class="grid gap-2 border-t border-zinc-200 p-4 dark:border-zinc-800">
        {#if !options.apiManagement}
            <P class="flex items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                <Icon name="lock" class="mt-0.75 size-3.5 shrink-0" />
                {m.summary_no_management()}
            </P>

            <Button class="mb-1 justify-self-start" size="xs" color="alternative" disabled={shortener.submitting} onclick={turnOnManagement}>
                {m.summary_turn_on_management()}
            </Button>
        {/if}

        <div class="mb-2">
            <LegalConsent />
        </div>

        <Button
            id={createId}
            class={`gap-2 ${ GLOW_BUTTON }`}
            color="primary"
            shadow
            disabled={!canCreate}
            aria-describedby={blocker === null ? undefined : blockerId}
            onclick={create}
        >
            {#if shortener.submitting}
                <Spinner class="me-1" size="4" color="gray" />
                {m.summary_creating( { done: shortener.progress, count } )}
            {:else}
                {createLabel}
            {/if}
        </Button>

        <P
            class={[ "text-center text-xs empty:hidden", isMistake ? "text-red-700 dark:text-red-400" : "text-zinc-600 dark:text-zinc-400" ]}
            id={blockerId}
            role="status"
        >
            {blocker ?? ""}
        </P>

        {#if access.canCreate && problems.length > 0}
            <div class="mb-1 flex flex-wrap justify-center gap-1.5" role="group" aria-label={m.summary_problems()}>
                {#each problems as { label, field } ( field )}
                    <Button size="xs" color="alternative" onclick={() => goToField( field )}>{label}</Button>
                {/each}
            </div>
        {/if}

        <Button class="gap-2" color="alternative" disabled={shortener.submitting} onclick={backToAddresses}>
            <Icon name="back" />
            {m.summary_back()}
        </Button>

        {#if showsCaptcha}
            <P class="flex items-start justify-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                <Icon name="shield" class="mt-px size-3.5 shrink-0" />
                {m.common_captcha()}
            </P>
        {/if}
    </div>

    {#if !leadsWithKey}
        <SummaryKey />
    {/if}
</aside>

<SummaryJump target={summary} {createId} />
