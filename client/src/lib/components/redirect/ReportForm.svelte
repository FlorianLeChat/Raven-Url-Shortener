<script lang="ts">
    /**
     * Report of a link, opened under the warning of the redirection page: the reason, and an optional email address
     * to hear the outcome of the review, kept only once the visitor agrees to it. It is an inline panel rather than a
     * dialog: the visitor still sees the destination they are reporting. As it opens, the page scrolls its top just
     * under the sticky header, so its title shows and the header covers none of its fields, then the reason field
     * takes the focus without scrolling again.
     *
     * The anti-robot check, when enabled, runs once the report is sent. A refusal of the API is shown with its own
     * words, already translated: beside the field it names, or above the buttons. Once sent, the panel says so and
     * keeps no field, so the same report is not sent twice, and takes the focus the button leaves.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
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
    import { access } from "#lib/state/access.svelte.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import Textarea from "flowbite-svelte/Textarea.svelte";
    import type { ApiError, ReportInput } from "#lib/api/types.js";
    import { REPORT_REASON_LENGTH, REPORT_EMAIL_MAX_LENGTH } from "#lib/config/report.js";

    let { linkId, onclose, onsent }: { linkId: string; onclose: () => void; onsent: () => void } = $props();

    const titleId = $props.id();

    let reason = $state( "" );
    let email = $state( "" );
    let consent = $state( false );
    let sending = $state( false );
    let sent = $state( false );
    let panel = $state<HTMLElement>();
    let reasonField = $state<HTMLTextAreaElement>();
    let errors = $state<{ reason?: string; email?: string; general?: string }>( {} );

    const reasonLength = $derived( reason.trim().length );
    const hasEmail = $derived( email.trim() !== "" );
    const isReasonValid = $derived( reasonLength >= REPORT_REASON_LENGTH.min && reasonLength <= REPORT_REASON_LENGTH.max );
    const canSend = $derived( isReasonValid && ( !hasEmail || consent ) && !sending );

    /**
     * Spreads the refusal of the API over the fields it names, the rest above the buttons.
     *
     * @param error Error body of the API.
     * @author Claude
     */
    const showRefusal = ( error: ApiError ): void =>
    {
        const reasonError = error.errors?.reason?.[ 0 ]?.message;
        const emailError = error.errors?.email?.[ 0 ]?.message;
        const isFieldError = reasonError !== undefined || emailError !== undefined;

        errors = { reason: reasonError, email: emailError, general: isFieldError ? undefined : error.message };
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

        if ( !canSend )
        {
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

            return;
        }

        if ( captcha !== undefined )
        {
            input.captcha = captcha;
        }

        const result = await reportLink( linkId, input );

        sending = false;

        if ( result.ok )
        {
            sent = true;
            onsent();
            panel?.focus();
        }
        else if ( result.error === "network" )
        {
            errors = { general: m.common_error_network() };
        }
        else
        {
            showRefusal( result.error );
        }
    };

    onMount( () =>
    {
        const reduceMotion = window.matchMedia( "(prefers-reduced-motion: reduce)" ).matches;

        panel?.scrollIntoView( { block: "start", behavior: reduceMotion ? "instant" : "smooth" } );
        reasonField?.focus( { preventScroll: true } );
    } );
</script>

<section
    class="mt-6 max-w-3xl rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    id="report"
    tabindex="-1"
    bind:this={panel}
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
            {m.report_title()}
        </Heading>

        {#if !sent}
            <P class="mt-1 max-w-prose text-sm text-zinc-600 dark:text-zinc-400">{m.report_lead()}</P>
        {/if}
    </div>

    {#if sent}
        <P class="flex items-start gap-2 p-4 text-sm text-zinc-950 dark:text-zinc-100" role="status">
            <Icon name="check" class="mt-0.5 size-4 text-primary-700 dark:text-primary-400" />
            {m.report_sent()}
        </P>
    {:else}
        <form class="grid gap-4 p-4" onsubmit={send}>
            <div>
                <Label class="mb-1.5" for="report-reason">{m.report_reason_label()}</Label>

                <Textarea
                    id="report-reason"
                    class={[
                        "w-full",
                        errors.reason
                            ? "border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/30 dark:text-red-200"
                            : "dark:border-gray-600 dark:bg-gray-700"
                    ]}
                    rows={5}
                    maxlength={REPORT_REASON_LENGTH.max}
                    placeholder={m.report_reason_placeholder()}
                    bind:value={reason}
                    bind:elementRef={reasonField}
                    aria-invalid={errors.reason !== undefined}
                    aria-describedby="report-reason-help"
                />

                <Helper class={[ "mt-1.5 flex justify-between gap-3", errors.reason && "text-red-700 dark:text-red-400" ]} id="report-reason-help">
                    <span>{errors.reason ?? m.report_reason_help( { min: REPORT_REASON_LENGTH.min, max: REPORT_REASON_LENGTH.max } )}</span>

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
                    aria-invalid={errors.email !== undefined}
                    aria-describedby="report-email-help"
                />

                <Helper class={[ "mt-1.5", errors.email && "text-red-700 dark:text-red-400" ]} id="report-email-help">
                    {errors.email ?? m.report_email_help()}
                </Helper>
            </div>

            {#if hasEmail}
                <Checkbox class="mt-0.5 shrink-0" classes={{ div: "items-start gap-2.5 font-normal" }} bind:checked={consent}>
                    {m.report_consent()}
                </Checkbox>
            {/if}

            {#if errors.general}
                <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                    <Icon name="error" class="mt-0.5 size-3.5" />
                    {errors.general}
                </P>
            {/if}

            <div class="flex flex-wrap items-center justify-end gap-3 max-sm:flex-col-reverse max-sm:items-stretch">
                {#if access.captchaEnabled}
                    <P class="me-auto flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                        <Icon name="shield" class="size-3.5" />
                        {m.common_captcha()}
                    </P>
                {/if}

                <Button color="alternative" disabled={sending} onclick={onclose}>{m.common_cancel()}</Button>

                <Button class="gap-2" type="submit" color="alternative" disabled={!canSend}>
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
