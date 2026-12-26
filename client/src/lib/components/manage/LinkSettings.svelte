<script lang="ts">
    /**
     * Settings of a managed link, one field a row: the target address, the slug, the password, the expiration date
     * and the visit limit. What its key holds is set from the tab of the key (see KeySettings), which a line at the end opens.
     * The API refuses to change a disabled link, or a reported one waiting for its review, so its fields stay locked
     * meanwhile, and the card says why. They also stay locked for the creator while a trust request waits for its review. The current password is never shown: only whether the link has one. The date and
     * the visit limit keep to the bounds of the API, and the date offers the durations of the shortener. While the administrator
     * has closed the expiration, a creator only sees a date set before, to remove it.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import SettingField from "./SettingField.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { access } from "#lib/state/access.svelte.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { CODE_MARK, type FieldQuestion } from "#lib/config/manage.js";
    import { MAX_VISITS_RANGE } from "#lib/config/shortener.js";
    import DurationPresets from "#lib/components/ui/DurationPresets.svelte";
    import { describeLock, isLinkLocked, isAwaitingTrust } from "#lib/utils/manage.js";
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
    const canSetExpiration = $derived( access.features.expiration || manager.role === "admin" );
    const longest = $derived( manager.role === "admin" ? EXPIRATION_DAYS_MAX : access.limits.expirationDays );
    const range = $derived( expirationRange( longest ) );
    const isLocked = $derived( isLinkLocked( link ) || isAwaitingTrust( link ) );

    const isSlugEdited = $derived( manager.draftOf( "slug" ) !== undefined );
    const isDeletedAtLimit = $derived( link.options.maxVisitsAction === "delete" );

    /**
     * Opens the tab of the key, which holds the webhook, the broker and the reminder, and gives it the focus.
     *
     * @author Claude
     */
    const openKey = (): void =>
    {
        manager.linkTab = "key";
        void focusAfterUpdate( "key" );
    };

    /**
     * What the visit limit holds: the visits used and what happens at the limit, then the numbers the API accepts.
     *
     * @author Claude
     */
    const visitsHelp = $derived.by( () =>
    {
        if ( maxVisits === null )
        {
            return `${ m.manage_setting_visits_unset() } ${ m.manage_setting_visits_range() }`;
        }

        const used = { visits: formatNumber( link.options.visits ), max: formatNumber( maxVisits ) };

        return isDeletedAtLimit ? m.manage_setting_visits_set_delete( used ) : m.manage_setting_visits_set( used );
    } );

    /**
     * Question asked before the slug changes, since the short links already shared stop working.
     *
     * @author Claude
     */
    const confirmSlug = (): FieldQuestion => ( {
        help: m.manage_setting_slug_help,
        confirm: m.manage_action_slug_confirm,
        code: link.slug,
        question: () => m.manage_action_slug_question( { slug: CODE_MARK } )
    } );

    /**
     * Question asked before a visit limit the link has already reached, which closes it.
     *
     * @param next Limit typed.
     * @returns The question, or `null` when visits are left.
     * @author Claude
     */
    const confirmLimit = ( next: string ): FieldQuestion | null =>
    {
        const { visits } = link.options;

        if ( Number( next ) > visits )
        {
            return null;
        }

        return {
            help: isDeletedAtLimit ? m.manage_setting_visits_low_delete : m.manage_setting_visits_low_expire,
            confirm: m.manage_setting_visits_low_confirm,
            question: () => m.manage_setting_visits_low_question( { max: formatNumber( Number( next ) ), visits: formatNumber( visits ) } ),
            destructive: isDeletedAtLimit
        };
    };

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
            {describeLock( link ) ?? m.manage_settings_lead()}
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
            help={isSlugEdited ? m.manage_setting_slug_help() : m.manage_setting_slug_idle()}
            isWarning={isSlugEdited}
            confirmSave={confirmSlug}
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
                problem={describeExpirationRange( longest )}
                initial={expiresAt ? toDateTimeInput( readApiDate( expiresAt ) ) : ""}
                isSet={expiresAt !== null}
                disabled={isLocked}
            >
                {#snippet shortcuts( write )}
                    {#if canSetExpiration}
                        <DurationPresets
                            {longest}
                            disabled={isLocked}
                            value={String( manager.draftOf( "expiresAt" ) ?? "" )}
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
            problem={m.options_max_visits_problem()}
            help={visitsHelp}
            confirmSave={confirmLimit}
            initial={maxVisits === null ? "" : String( maxVisits )}
            isSet={maxVisits !== null}
            disabled={isLocked}
        />

        {#if link.options.apiKeyExpiresAt}
            <div class="flex items-center justify-between gap-x-4 px-4 py-3">
                <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.manage_settings_key_hint()}</P>
                <Button class="min-h-11 shrink-0 sm:min-h-0" size="xs" color="alternative" onclick={openKey}>{m.manage_settings_key_open()}</Button>
            </div>
        {/if}
    </div>
</section>
