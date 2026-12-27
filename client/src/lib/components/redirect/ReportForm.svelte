<script lang="ts">
    /**
     * Report of a link: the reason, and an optional email address to hear the outcome of the review, kept only once
     * the visitor agrees to it. Under the warning of the redirection page, it is an inline panel rather than a dialog:
     * the visitor still sees the destination they are reporting. As it opens, the page scrolls its top just under the
     * sticky header, so its title shows and the header covers none of its fields, then the reason field takes the
     * focus without scrolling again.
     *
     * On the report page, no `linkId` is given: a first field asks for the short link, so a link the visitor trusts,
     * which skips the warning, can be reported too, and reporting counts no visit. A link kept on another server than
     * the current one is reported from its own warning page, which that field leads to, since the anti-robot check and
     * the report go to the server holding the link. The title of the page names the form there, so its own is left to
     * screen readers. Sending is the main action of that page, so its button is the
     * primary one there, and a secondary one under the warning, whose main button follows the link.
     *
     * Sent with something missing, or an email address that is none, the form says so under each field concerned and
     * focuses the first one.
     *
     * The anti-robot check, when enabled, runs once the report is sent. A refusal of the API is shown with its own
     * words, already translated: under the field it names, which takes the focus, or above the buttons. Once sent, the
     * panel says so and keeps no field, so the same report is not sent twice, and takes the focus the button leaves.
     * The report of a link kept on another server goes to the administrator of that server, which the panel names.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import { isEmail } from "#lib/utils/text.js";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import { reportLink } from "#lib/api/reports.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { solveCaptcha } from "#lib/api/captcha.js";
    import { formatNumber } from "#lib/utils/format.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import Textarea from "flowbite-svelte/Textarea.svelte";
    import { reportEmailRetention } from "#lib/utils/limits.js";
    import type { ApiError, ReportInput } from "#lib/api/types.js";
    import { restoreFocus, focusAfterUpdate } from "#lib/utils/browser.js";
    import { serverName as nameOf } from "#lib/utils/api-server.js";
    import { REPORT_REASON_LENGTH, REPORT_EMAIL_MAX_LENGTH } from "#lib/config/report.js";
    import { reportPageUrl, readOtherServer, readReportedLink } from "#lib/utils/links.js";

    let {
        linkId,
        serverName = null,
        sent = $bindable( false ),
        onclose,
        onsent
    }: { linkId?: string; serverName?: string | null; sent?: boolean; onclose?: () => void; onsent?: () => void } = $props();

    const titleId = $props.id();
    const submitId = `${ titleId }-submit`;
    const consentHelpId = `${ titleId }-consent-help`;

    let link = $state( "" );
    let reason = $state( "" );
    let email = $state( "" );
    let consent = $state( false );
    let sending = $state( false );
    let panel = $state<HTMLElement>();
    let reasonField = $state<HTMLTextAreaElement>();
    let errors = $state<{ link?: string; reason?: string; email?: string; consent?: string; general?: string }>( {} );

    const asksLink = $derived( linkId === undefined );
    const otherServer = $derived( asksLink ? readOtherServer( link ) : null );
    const reasonLength = $derived( reason.trim().length );
    const hasEmail = $derived( email.trim() !== "" );
    const isReasonValid = $derived( reasonLength >= REPORT_REASON_LENGTH.min && reasonLength <= REPORT_REASON_LENGTH.max );

    /**
     * Says under each field what the form still waits for, and moves the focus to the first one. A link of another
     * server keeps the message already under its field.
     *
     * @returns Whether something was missing.
     * @author Claude
     */
    const refuseMissing = (): boolean =>
    {
        const isLinkMissing = asksLink && link.trim() === "";
        const isEmailWrong = hasEmail && !isEmail( email );
        const isConsentMissing = hasEmail && !consent;
        const field = [
            { name: "link", isMissing: isLinkMissing || otherServer !== null },
            { name: "reason", isMissing: !isReasonValid },
            { name: "email", isMissing: isEmailWrong },
            { name: "consent", isMissing: isConsentMissing }
        ].find( ( { isMissing } ) => isMissing );

        if ( field === undefined )
        {
            return false;
        }

        errors = {
            link: isLinkMissing ? m.report_missing_link() : undefined,
            reason: isReasonValid ? undefined : m.report_missing_reason( { min: REPORT_REASON_LENGTH.min } ),
            email: isEmailWrong ? m.options_reminder_problem() : undefined,
            consent: isConsentMissing ? m.report_missing_consent() : undefined
        };
        void focusAfterUpdate( `report-${ field.name }` );

        return true;
    };

    /**
     * Spreads the refusal of the API over the fields it names, the first of which takes the focus, the rest above the
     * buttons. A link the API does not know shows under the field that names it, when the form has one.
     *
     * @param status Status of the answer.
     * @param error Error body of the API.
     * @author Claude
     */
    const showRefusal = ( status: number, error: ApiError ): void =>
    {
        const link = asksLink && status === 404 ? error.message : undefined;
        const reason = error.errors?.reason?.[ 0 ]?.message;
        const email = error.errors?.email?.[ 0 ]?.message;
        const field = Object.entries( { link, reason, email } ).find( ( [ , problem ] ) => problem !== undefined )?.[ 0 ];

        errors = { link, reason, email, general: field === undefined ? error.message : undefined };

        if ( field === undefined )
        {
            void restoreFocus( submitId );
        }
        else
        {
            void focusAfterUpdate( `report-${ field }` );
        }
    };

    /**
     * Solves the anti-robot check when it is enabled, then files the report.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const send = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        if ( sending || refuseMissing() )
        {
            return;
        }

        const identifier = linkId ?? readReportedLink( link );

        if ( identifier === null )
        {
            errors = { link: m.report_link_invalid() };
            void focusAfterUpdate( "report-link" );

            return;
        }

        sending = true;
        errors = {};

        const input: ReportInput = { reason: reason.trim() };
        const captcha = await solveCaptcha( access.captchaEnabled );

        if ( hasEmail )
        {
            input.email = email.trim();
        }

        if ( captcha === null )
        {
            errors = { general: m.common_error_captcha() };
            sending = false;
            void restoreFocus( submitId );

            return;
        }

        if ( captcha !== undefined )
        {
            input.captcha = captcha;
        }

        const result = await reportLink( identifier, input );

        sending = false;

        if ( result.ok )
        {
            sent = true;
            onsent?.();
            panel?.focus();
        }
        else if ( result.error === "network" )
        {
            errors = { general: m.common_error_network() };
            void restoreFocus( submitId );
        }
        else
        {
            showRefusal( result.status, result.error );
        }
    };

    /**
     * Empties the form for another link, the email address and its consent staying since the reporter is the same, and
     * moves the focus to the link.
     *
     * @author Claude
     */
    const startAgain = (): void =>
    {
        sent = false;
        link = "";
        reason = "";
        void focusAfterUpdate( "report-link" );
    };

    onMount( () =>
    {
        if ( asksLink )
        {
            return;
        }

        const reduceMotion = window.matchMedia( "(prefers-reduced-motion: reduce)" ).matches;

        panel?.scrollIntoView( { block: "start", behavior: reduceMotion ? "instant" : "smooth" } );
        reasonField?.focus( { preventScroll: true } );
    } );
</script>

<section
    class="mt-6 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    id="report"
    tabindex="-1"
    bind:this={panel}
    aria-labelledby={titleId}
>
    <div class={[ "border-b border-zinc-200 px-4 py-3 dark:border-zinc-800", !sent && asksLink && "sr-only" ]}>
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
            {#if sent}
                {asksLink ? m.report_sent_next() : m.report_sent_title()}
            {:else}
                {asksLink ? m.report_page_title() : m.report_title()}
            {/if}
        </Heading>

        {#if !sent && !asksLink}
            <P class="mt-1 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.report_lead()}</P>

            {#if serverName !== null}
                <P class="mt-1 max-w-reading text-sm font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50">
                    {m.report_lead_server( { server: serverName } )}
                </P>
            {/if}
        {/if}
    </div>

    {#if sent}
        <div class="grid justify-items-start gap-4 p-4">
            <P class="flex items-start gap-2 text-sm text-zinc-950 dark:text-zinc-100" role="status">
                <Icon name="check" class="mt-0.5 size-4 shrink-0 text-primary-700 dark:text-primary-400" />
                {m.report_sent()}
            </P>

            {#if asksLink}
                <Button color="alternative" onclick={startAgain}>{m.report_again()}</Button>
            {/if}
        </div>
    {:else}
        <form class="grid grid-cols-1 gap-4 p-4" novalidate onsubmit={send}>
            {#if asksLink}
                <div>
                    <Label class="mb-1.5" for="report-link">{m.report_link_label()}</Label>

                    <Input
                        id="report-link"
                        class="font-mono"
                        color={errors.link ? "red" : "default"}
                        placeholder={m.manage_link_placeholder()}
                        bind:value={link}
                        oninput={() => ( errors.link = undefined )}
                        autocapitalize="none"
                        autocomplete="off"
                        spellcheck="false"
                        aria-invalid={errors.link !== undefined}
                        aria-describedby="report-link-help"
                    />

                    <Helper class={[ "mt-1.5", errors.link && "text-red-700 dark:text-red-400" ]} id="report-link-help" aria-live="polite">
                        {#if errors.link}
                            {errors.link}
                        {:else if otherServer !== null}
                            {m.report_link_elsewhere( { server: nameOf( otherServer ) } )}
                            <A class="font-medium text-primary-700 dark:text-primary-400" href={reportPageUrl( link )}>
                                {m.report_link_elsewhere_open()}
                            </A>
                        {:else}
                            {m.report_link_help()}
                        {/if}
                    </Helper>
                </div>
            {/if}

            <div>
                <Label class="mb-1.5" for="report-reason">{m.report_reason_label()}</Label>

                <Textarea
                    id="report-reason"
                    class={[ "w-full", errors.reason ? "bg-red-50 dark:bg-red-950/30" : "dark:bg-gray-700" ]}
                    rows={5}
                    maxlength={REPORT_REASON_LENGTH.max}
                    placeholder={m.report_reason_placeholder()}
                    bind:value={reason}
                    bind:elementRef={reasonField}
                    oninput={() => ( errors.reason = undefined )}
                    aria-invalid={errors.reason !== undefined}
                    aria-describedby="report-reason-help"
                />

                <Helper class={[ "mt-1.5 flex justify-between gap-3", errors.reason && "text-red-700 dark:text-red-400" ]} id="report-reason-help">
                    <span aria-live="polite">{errors.reason ?? m.report_reason_help( { min: REPORT_REASON_LENGTH.min, max: REPORT_REASON_LENGTH.max } )}</span>

                    <span class="shrink-0 font-mono tabular-nums" aria-hidden="true">
                        {formatNumber( reasonLength )}/{formatNumber( REPORT_REASON_LENGTH.max )}
                    </span>
                </Helper>
            </div>

            <div>
                <Label class="mb-1.5" for="report-email">{m.report_email_label()}</Label>

                <Input
                    id="report-email"
                    type="email"
                    color={errors.email ? "red" : "default"}
                    maxlength={REPORT_EMAIL_MAX_LENGTH}
                    autocomplete="email"
                    bind:value={email}
                    oninput={() => ( errors.email = undefined )}
                    aria-invalid={errors.email !== undefined}
                    aria-describedby="report-email-help"
                />

                <Helper class={[ "mt-1.5 max-w-reading", errors.email && "text-red-700 dark:text-red-400" ]} id="report-email-help" aria-live="polite">
                    {errors.email ?? m.report_email_help()}
                </Helper>
            </div>

            {#if hasEmail}
                <div>
                    <Checkbox
                        id="report-consent"
                        class="mt-0.5 shrink-0"
                        classes={{ div: "items-start gap-2.5 font-normal" }}
                        bind:checked={consent}
                        onchange={() => ( errors.consent = undefined )}
                        aria-invalid={errors.consent !== undefined}
                        aria-describedby={errors.consent ? consentHelpId : undefined}
                    >
                        {m.report_consent( { duration: reportEmailRetention() } )}
                    </Checkbox>

                    {#if errors.consent}
                        <Helper class="mt-1.5 text-red-700 dark:text-red-400" id={consentHelpId}>{errors.consent}</Helper>
                    {/if}
                </div>
            {/if}

            {#if errors.general}
                <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                    <Icon name="error" class="mt-0.5 size-3.5" />
                    {errors.general}
                </P>
            {/if}

            <div class="flex flex-wrap items-center justify-end gap-3 max-sm:flex-col max-sm:flex-nowrap max-sm:items-stretch">
                {#if access.captchaEnabled}
                    <P class="me-auto flex items-center gap-1.5 text-xs max-sm:order-last max-sm:mx-auto text-zinc-600 dark:text-zinc-400">
                        <Icon name="shield" class="size-3.5" />
                        {m.common_captcha()}
                    </P>
                {/if}

                {#if onclose}
                    <Button color="alternative" disabled={sending} onclick={onclose}>{m.common_cancel()}</Button>
                {/if}

                <Button
                    id={submitId}
                    class={[ "gap-2", asksLink && GLOW_BUTTON ]}
                    type="submit"
                    color={asksLink ? "primary" : "alternative"}
                    shadow={asksLink}
                    disabled={sending}
                >
                    {#if sending}
                        <Spinner class="me-1" size="4" color="gray" />
                        {m.report_sending()}
                    {:else}
                        <Icon name="flag" />
                        {m.report_submit()}
                    {/if}
                </Button>
            </div>
        </form>
    {/if}
</section>
