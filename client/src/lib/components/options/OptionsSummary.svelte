<script lang="ts">
    /**
     * Summary of the options turned on beside the form, or a line saying the links have none, with the button creating
     * the links. It stays in view while the options scroll on wide screens. Between the options and the consent, the
     * key entry takes an administrator API key or an access key, as a checkout takes a promo code (see `SummaryKey`).
     * The button waits for the acceptance of the legal documents, asked just above it so the reader agrees at the
     * moment they create the links. What the button waits for, options to fix or the consent, given for the first time
     * or again after the documents changed, sits right under it and describes it, so a screen reader hears why it is
     * disabled. The note on the anti-robot check shows only when the check is enabled and the key applied in the
     * summary does not lift it, as the ALTCHA line of the footer does. Links created without their management can never
     * be changed by the reader, so the summary says so above the consent while the option is off. With it on, a row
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
    import { shortener } from "#lib/state/shortener.svelte.js";
    import LegalConsent from "#lib/components/legal/LegalConsent.svelte";
    import { recordResults, backToAddresses } from "#lib/utils/history.js";
    import { isSingular, formatNumber, formatLocalDateTime } from "#lib/utils/format.js";

    const titleId = $props.id();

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

    const hasExpiration = $derived( options.expirationEnabled && options.expiresAt !== "" );
    const expiration = $derived( hasExpiration ? formatLocalDateTime( options.expiresAt ) : null );

    const visitLimit = $derived.by( () =>
    {
        if ( !options.maxVisitsEnabled )
        {
            return null;
        }

        const count = formatNumber( options.maxVisits );

        return options.maxVisitsAction === "expire"
            ? m.summary_max_visits_expire( { count } )
            : m.summary_max_visits_delete( { count } );
    } );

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
        { label: m.common_password(), value: options.hasPassword ? m.common_yes() : null },
        { label: m.options_expiration_title(), value: expiration },
        { label: m.common_visit_limit(), value: visitLimit },
        { label: m.options_api_title(), value: options.apiManagement ? apiManagement : null },
        { label: m.results_api_key(), value: managementKey },
        { label: m.options_webhook_title(), value: options.webhookActive ? describeEvents( options.webhookEvents.length ) : null },
        { label: m.options_mqtt_title(), value: options.mqttActive ? describeEvents( options.mqttEvents.length ) : null }
    ].filter( ( row ) => row.value !== null ) );

    /**
     * Creates the links and, when at least one was created, throws confetti from the button that was pressed. Links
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

        const hasCreated = shortener.results.some( ( result ) => result.link !== null );

        if ( hasCreated && !shortener.hasUnsavedSecrets )
        {
            await celebrate( origin );
        }
    };

    const blockerId = `${ titleId }-blocker`;
    const createId = `${ titleId }-create`;

    const isBlockedByOptions = $derived( access.canCreate && ( !options.isValid || shortener.keyProblem === "full" ) );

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
        <Heading class="font-semibold text-base text-inherit dark:text-inherit" tag="h2" id={titleId}>{m.summary_title()}</Heading>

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

    <SummaryKey />

    <div class="grid gap-2 border-t border-zinc-200 p-4 dark:border-zinc-800">
        {#if !options.apiManagement}
            <P class="flex items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                <Icon name="lock" class="mt-0.75 size-3.5 shrink-0" />
                {m.summary_no_management()}
            </P>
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
            class={[ "text-center text-xs empty:hidden", isBlockedByOptions ? "text-red-700 dark:text-red-400" : "text-zinc-600 dark:text-zinc-400" ]}
            id={blockerId}
            role="status"
        >
            {blocker ?? ""}
        </P>

        <Button class="gap-2" color="alternative" disabled={shortener.submitting} onclick={backToAddresses}>
            <Icon name="back" />
            {m.summary_back()}
        </Button>

        {#if showsCaptcha}
            <P class="flex items-center justify-center gap-1.5 text-center text-xs text-zinc-600 dark:text-zinc-400">
                <Icon name="shield" class="size-3.5" />
                {m.common_captcha()}
            </P>
        {/if}
    </div>
</aside>

<SummaryJump target={summary} {createId} />
