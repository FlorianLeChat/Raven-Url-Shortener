<script lang="ts">
    /**
     * Settings of a managed link, one field a row: the target address, the slug, the password, the expiration date
     * and the visit limit, then the reminder address of a link with an API key, which says whether it is confirmed.
     * The API refuses to change a disabled link, or a reported one waiting for its review, so its fields stay locked
     * meanwhile, and the card says why. The current password is never shown: only whether the link has one.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import type { Link } from "#lib/api/types.js";
    import * as m from "#lib/locales/messages.js";
    import SettingField from "./SettingField.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { isLinkLocked } from "#lib/utils/manage.js";
    import { readApiDate, formatNumber, formatApiDate, toDateTimeInput } from "#lib/utils/format.js";

    let { link }: { link: Link } = $props();

    const titleId = $props.id();
    const expiresAt = $derived( link.options.expiresAt );
    const maxVisits = $derived( link.options.maxVisits );
    const reminder = $derived( link.options.reminder );
    const isLocked = $derived( isLinkLocked( link ) );

    const lead = $derived.by( () =>
    {
        if ( link.reported )
        {
            return m.manage_settings_under_review();
        }

        return link.enabled ? m.manage_settings_lead() : m.manage_settings_locked();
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

        <P class="mt-1 max-w-prose text-sm text-zinc-600 dark:text-zinc-400">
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

        <SettingField
            field="expiresAt"
            type="datetime-local"
            label={m.manage_setting_expires()}
            help={expiresAt ? m.manage_setting_expires_set( { date: formatApiDate( expiresAt ) } ) : m.manage_setting_expires_unset()}
            initial={expiresAt ? toDateTimeInput( readApiDate( expiresAt ) ) : ""}
            isSet={expiresAt !== null}
            disabled={isLocked}
        />

        <SettingField
            field="maxVisits"
            type="number"
            label={m.common_visit_limit()}
            help={maxVisits === null
                ? m.manage_setting_visits_unset()
                : m.manage_setting_visits_set( { visits: formatNumber( link.options.visits ), max: formatNumber( maxVisits ) } )}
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
        {/if}
    </div>
</section>
