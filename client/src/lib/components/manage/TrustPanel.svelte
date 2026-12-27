<script lang="ts">
    /**
     * Trust of a managed link: a trusted link skips the warning page of its visitors, and the panel says who vouched for
     * it: its domain, an access key or an administrator, or no one when the API kept no reason. The creator of a link
     * nobody vouched for asks the administrator to trust it, with a reason of 10 to 500 characters; the panel then shows
     * the request until its review, and lets the creator ask again 30 days after the last request. The API refuses a
     * request before that date, on a disabled link and on a reported one waiting for its review, so the form stays
     * locked meanwhile and says why. Sent with a reason too short, it says so under the field, which takes the focus.
     * The administrator, who would be asking themselves, reads the state of the link
     * without the form.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { requestTrust } from "#lib/api/manage.js";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import Textarea from "flowbite-svelte/Textarea.svelte";
    import { trustDelay } from "#lib/utils/limits.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { TRUST_SOURCES, TRUST_REASON_LENGTH } from "#lib/config/manage.js";
    import { formatApiDate, formatNumber, formatInstant } from "#lib/utils/format.js";
    import { isLinkLocked, isUnderReview, isAwaitingTrust, getNextTrustRequestDate } from "#lib/utils/manage.js";

    let { link }: { link: ManagedLink } = $props();

    const titleId = $props.id();

    let reason = $state( "" );
    let sending = $state( false );
    let error = $state<string | null>( null );

    const latest = $derived( link.trustRequest );
    const isPending = $derived( latest?.status === "pending" );
    const nextDate = $derived( getNextTrustRequestDate( link ) );
    const isLocked = $derived( isLinkLocked( link ) || nextDate !== null );
    const reasonLength = $derived( reason.trim().length );
    const isReasonValid = $derived( reasonLength >= TRUST_REASON_LENGTH.min && reasonLength <= TRUST_REASON_LENGTH.max );

    const help = $derived.by( () =>
    {
        if ( isLinkLocked( link ) )
        {
            return isUnderReview( link ) ? m.manage_settings_under_review() : m.manage_trust_locked();
        }

        if ( nextDate !== null )
        {
            return m.manage_trust_wait( { period: trustDelay(), date: formatInstant( nextDate ) } );
        }

        return m.manage_trust_reason_help( TRUST_REASON_LENGTH );
    } );

    /**
     * Sends the request, then shows it as pending and moves the focus to the title, since the form is gone.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const send = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        if ( sending || manager.link === null )
        {
            return;
        }

        if ( !isReasonValid )
        {
            error = m.manage_trust_missing( { min: TRUST_REASON_LENGTH.min } );
            await focusAfterUpdate( "trust-reason" );

            return;
        }

        sending = true;
        error = null;

        const result = await requestTrust( link.id, manager.key, reason.trim() );

        sending = false;

        if ( !result.ok )
        {
            error = result.error === "network"
                ? m.common_error_network()
                : result.error.errors?.reason?.[ 0 ]?.message ?? result.error.message;

            return;
        }

        const { id, status, createdAt, reviewedAt } = result.data;

        manager.link = { ...manager.link, trustRequest: { id, reason: result.data.reason, status, createdAt, reviewedAt } };
        reason = "";
        await focusAfterUpdate( titleId );
    };
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId} tabindex={-1}>
            {m.manage_trust_title()}
        </Heading>

        <P class="mt-1 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">
            {link.trusted ? m.manage_trust_done() : m.manage_trust_lead()}
        </P>
    </div>

    {#if link.trusted}
        <P class="flex items-start gap-2 p-4 text-sm text-zinc-950 dark:text-zinc-100">
            <Icon name="shield" class="mt-0.5 size-4 text-primary-700 dark:text-primary-400" />
            {link.trustedBy ? TRUST_SOURCES[ link.trustedBy ]() : m.manage_trust_granted()}
        </P>
    {:else if latest && isPending}
        <div class="grid gap-2 p-4 text-sm">
            <P class="flex flex-wrap items-center gap-2 text-sm text-zinc-950 dark:text-zinc-100">
                <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.manage_trust_pending()}</Badge>
                {m.manage_trust_sent( { date: formatApiDate( latest.createdAt ) } )}
                {#if isAwaitingTrust( link )}
                    {m.manage_trust_locks()}
                {/if}
            </P>

            <blockquote class="border-s border-zinc-200 ps-3 text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                {latest.reason}
            </blockquote>
        </div>
    {:else if manager.role === "admin"}
        <P class="p-4 text-sm text-zinc-950 dark:text-zinc-100">{m.manage_trust_none()}</P>
    {:else}
        <form class="grid gap-4 p-4" onsubmit={send}>
            {#if latest?.status === "rejected" && latest.reviewedAt}
                <P class="text-sm text-zinc-950 dark:text-zinc-100">
                    {m.manage_trust_rejected( { date: formatApiDate( latest.reviewedAt ) } )}
                </P>
            {/if}

            <div>
                <Label class="mb-1.5" for="trust-reason">{m.manage_trust_reason_label()}</Label>

                <Textarea
                    id="trust-reason"
                    class={[
                        "w-full",
                        error
                            ? "border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/30 dark:text-red-200"
                            : "dark:border-gray-600 dark:bg-gray-700"
                    ]}
                    rows={4}
                    maxlength={TRUST_REASON_LENGTH.max}
                    placeholder={m.manage_trust_reason_placeholder()}
                    disabled={isLocked}
                    bind:value={reason}
                    oninput={() => ( error = null )}
                    aria-invalid={error !== null}
                    aria-describedby="trust-reason-help"
                />

                <Helper class={[ "mt-1.5 flex justify-between gap-3", error && "text-red-700 dark:text-red-400" ]} id="trust-reason-help">
                    <span aria-live="polite">{error ?? help}</span>

                    <span class="shrink-0 font-mono tabular-nums" aria-hidden="true">
                        {formatNumber( reasonLength )}/{formatNumber( TRUST_REASON_LENGTH.max )}
                    </span>
                </Helper>
            </div>

            <Button class="gap-2 justify-self-end max-sm:justify-self-stretch" type="submit" color="alternative" disabled={sending || isLocked}>
                {#if sending}
                    <Spinner class="me-1" size="4" color="gray" />
                {:else}
                    <Icon name="shield" />
                {/if}

                {m.manage_trust_submit()}
            </Button>
        </form>
    {/if}
</section>
