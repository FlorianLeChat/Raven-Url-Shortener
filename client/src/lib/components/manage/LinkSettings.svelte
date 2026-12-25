<script lang="ts">
    /**
     * Settings of a managed link, one field a row: the target address, the slug, the password, the expiration date
     * and the visit limit, then the reminder address of a link with an API key, which says whether it is confirmed.
     * The API refuses to change a disabled link, or a reported one waiting for its review, so its fields stay locked
     * meanwhile, and the card says why. They also stay locked for the creator while a trust request waits for its review. The current password is never shown: only whether the link has one. The date and
     * the visit limit keep to the bounds of the API, and the date offers the durations of the shortener. A last line says
     * where the webhook and the MQTT broker of the key are changed, since this page does not. While the administrator
     * has closed the expiration, a creator only sees a date set before, to remove it.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import SettingField from "./SettingField.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { access } from "#lib/state/access.svelte.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { server } from "#lib/state/api-server.svelte.js";
    import { MAX_VISITS_RANGE } from "#lib/config/shortener.js";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import DurationPresets from "#lib/components/ui/DurationPresets.svelte";
    import { isLinkLocked, isUnderReview, isAwaitingTrust } from "#lib/utils/manage.js";
    import { readApiDate, formatNumber, formatApiDate, toDateTimeInput, formatLocalDateTime } from "#lib/utils/format.js";
    import {
        expirationIn,
        expirationRange,
        EXPIRATION_DAYS_MAX,
        describeExpirationRange
    } from "#lib/utils/expiration.js";

    let { link }: { link: ManagedLink } = $props();

    const titleId = $props.id();

    const expiresAt = $derived( link.options.expiresAt );
    const maxVisits = $derived( link.options.maxVisits );
    const reminder = $derived( link.options.reminder );
    const canSetExpiration = $derived( access.features.expiration || manager.role === "admin" );
    const longest = $derived( manager.role === "admin" ? EXPIRATION_DAYS_MAX : access.limits.expirationDays );
    const range = $derived( expirationRange( longest ) );
    const isLocked = $derived( isLinkLocked( link ) || isAwaitingTrust( link ) );

    /**
     * What the expiry field holds: the date typed, spelled out, or the saved one, then the dates the API accepts.
     *
     * @author Claude
     */
    const expiryHelp = $derived.by( () =>
    {
        const typed = manager.draftOf( "expiresAt" );
        const bounds = describeExpirationRange( longest );

        if ( typed )
        {
            return `${ m.options_expiration_reading( { date: formatLocalDateTime( String( typed ), "full" ) } ) } ${ bounds }`;
        }

        const saved = expiresAt === null
            ? m.manage_setting_expires_unset()
            : m.manage_setting_expires_set( { date: formatApiDate( expiresAt ) } );

        return `${ saved } ${ bounds }`;
    } );

    const lead = $derived.by( () =>
    {
        if ( isUnderReview( link ) )
        {
            return m.manage_settings_under_review();
        }

        if ( !link.enabled )
        {
            return m.manage_settings_locked();
        }

        return isAwaitingTrust( link ) ? m.manage_settings_awaiting_trust() : m.manage_settings_lead();
    } );

    const reminderHelp = $derived.by( () =>
    {
        if ( reminder === null )
        {
            return m.manage_setting_reminder_unset();
        }

        return reminder.confirmed ? m.manage_setting_reminder_confirmed() : m.manage_setting_reminder_pending();
    } );
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
            {m.manage_settings_title()}
        </Heading>

        <P class="mt-1 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">
            {lead}
        </P>
    </div>

    <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
        <SettingField
            field="url"
            type="url"
            label={m.manage_setting_url()}
            help={m.manage_setting_url_help()}
            initial={link.url}
            disabled={isLocked}
        />

        <SettingField
            field="slug"
            label={m.common_slug()}
            help={m.manage_setting_slug_help()}
            initial={link.slug}
            disabled={isLocked}
        />

        <SettingField
            field="password"
            type="password"
            label={m.common_password()}
            help={link.options.passwordProtected ? m.manage_setting_password_set() : m.manage_setting_password_unset()}
            isSet={link.options.passwordProtected}
            disabled={isLocked}
        />

        {#if canSetExpiration || expiresAt !== null}
            <SettingField
                field="expiresAt"
                type="datetime-local"
                label={m.manage_setting_expires()}
                min={range.min}
                max={range.max}
                help={canSetExpiration ? expiryHelp : m.manage_setting_expires_closed()}
                initial={expiresAt ? toDateTimeInput( readApiDate( expiresAt ) ) : ""}
                isSet={expiresAt !== null}
                disabled={isLocked}
            >
                {#snippet shortcuts( write )}
                    {#if canSetExpiration}
                        <DurationPresets
                            {longest}
                            disabled={isLocked}
                            onpick={( days ) => write( expirationIn( days, longest ) )}
                        />
                    {/if}
                {/snippet}
            </SettingField>
        {/if}

        <SettingField
            field="maxVisits"
            type="number"
            min={MAX_VISITS_RANGE.min}
            max={MAX_VISITS_RANGE.max}
            label={m.common_visit_limit()}
            help={maxVisits === null
                ? `${ m.manage_setting_visits_unset() } ${ m.manage_setting_visits_range() }`
                : `${ m.manage_setting_visits_set( { visits: formatNumber( link.options.visits ), max: formatNumber( maxVisits ) } ) } ${ m.manage_setting_visits_range() }`}
            initial={maxVisits === null ? "" : String( maxVisits )}
            isSet={maxVisits !== null}
            disabled={isLocked}
        />

        {#if link.options.apiKeyExpiresAt !== null}
            <SettingField
                field="reminderEmail"
                type="email"
                label={m.manage_setting_reminder()}
                help={reminderHelp}
                initial={reminder?.email ?? ""}
                isSet={reminder !== null}
                disabled={isLocked}
            />

            <P class="px-4 py-3 text-sm text-zinc-600 dark:text-zinc-400">
                {m.manage_settings_destinations()}
                <A class="gap-1 py-0.5" href={`${ server.url }/docs`} target="_blank" rel="external noopener noreferrer">
                    {m.header_api_documentation()}
                    <NewTabMark />
                </A>
            </P>
        {/if}
    </div>
</section>
