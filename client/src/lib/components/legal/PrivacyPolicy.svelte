<script lang="ts">
    /**
     * Text of the privacy policy: who is responsible, what the browser keeps and the optional audience measurement,
     * whose opt-out sentence shows unless the administrator turned the analytics on without honouring Do Not Track,
     * what the server stores for a link, for its reminder address, for a report and for the statistics of a visit and
     * how long, the technical logs, who receives the data, the servers other than the one
     * of the site, the legal basis and the rights of the reader, with the contact address of the legal notice and the
     * CNIL on a site under French law.
     * An index opens the page, since a visitor comes for one subject of it, and the links they trust are listed where
     * the footer and the warning page send them, with a way back on each (see TrustedLinks).
     * Each fact follows the API: change this text when the API changes what it stores or how long it keeps it.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import LegalFact from "./LegalFact.svelte";
    import LegalSection from "./LegalSection.svelte";
    import TrustedLinks from "./TrustedLinks.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { siteLegal } from "#lib/state/site-legal.svelte.js";
    import { TRUSTED_LINKS_ID } from "#lib/config/legal.js";
    import {
        keyGrace,
        trustRetention,
        reportRetention,
        unvisitedRetention,
        statisticsRetention,
        reportEmailRetention
    } from "#lib/utils/limits.js";

    const unvisited = $derived( unvisitedRetention() );
    const isFrench = $derived( siteLegal.facts?.country === "FR" );

    const sections = [
        { id: "controller", title: m.privacy_controller_title },
        { id: "browser", title: m.privacy_browser_title },
        { id: TRUSTED_LINKS_ID, title: m.privacy_trusted_title },
        { id: "links", title: m.privacy_links_title },
        { id: "reminder", title: m.privacy_reminder_title },
        { id: "reports", title: m.privacy_reports_title },
        { id: "trust", title: m.privacy_trust_title },
        { id: "visits", title: m.privacy_visits_title },
        { id: "logs", title: m.privacy_logs_title },
        { id: "sharing", title: m.privacy_sharing_title },
        { id: "servers", title: m.privacy_server_title },
        { id: "basis", title: m.privacy_basis_title },
        { id: "rights", title: m.privacy_rights_title }
    ];
</script>

<nav aria-label={m.privacy_index()}>
    <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50">{m.privacy_index()}</P>

    <ul class="mt-1 gap-x-6 sm:columns-2">
        {#each sections as section ( section.id )}
            <li class="break-inside-avoid">
                <A class="block py-3 text-sm text-primary-700 sm:py-1 dark:text-primary-400" href={`#${ section.id }`}>{section.title()}</A>
            </li>
        {/each}
    </ul>
</nav>

<LegalSection id="controller" title={m.privacy_controller_title()}>
    <P class="leading-7">{m.privacy_controller_text()}</P>
</LegalSection>

<LegalSection id="browser" title={m.privacy_browser_title()}>
    <P class="leading-7">{m.privacy_browser_text()}</P>

    <P class="leading-7">
        {m.privacy_browser_statistics()}

        {#if access.analytics?.respectDnt !== false}
            {m.privacy_browser_statistics_opt_out()}
        {/if}
    </P>
</LegalSection>

<LegalSection id={TRUSTED_LINKS_ID} title={m.privacy_trusted_title()}>
    <TrustedLinks />
</LegalSection>

<LegalSection id="links" title={m.privacy_links_title()}>
    <P class="leading-7">{m.privacy_links_text()}</P>

    <P class="leading-7">{m.privacy_check_text()}</P>

    <P class="leading-7">{m.privacy_check_google()}</P>

    <P class="leading-7">
        {unvisited === null ? m.privacy_retention_text_unlimited() : m.privacy_retention_text( { delay: unvisited } )}
    </P>
</LegalSection>

<LegalSection id="reminder" title={m.privacy_reminder_title()}>
    <P class="leading-7">{m.privacy_reminder_text()}</P>

    <P class="leading-7">{m.privacy_reminder_retention( { grace: keyGrace() } )}</P>
</LegalSection>

<LegalSection id="reports" title={m.privacy_reports_title()}>
    <P class="leading-7">{m.privacy_reports_text()}</P>

    <P class="leading-7">
        {m.privacy_reports_retention( { email: reportEmailRetention(), report: reportRetention() } )}
    </P>
</LegalSection>

<LegalSection id="trust" title={m.privacy_trust_title()}>
    <P class="leading-7">{m.privacy_trust_text( { duration: trustRetention() } )}</P>
</LegalSection>

<LegalSection id="visits" title={m.privacy_visits_title()}>
    <P class="leading-7">{m.privacy_visits_text( { retention: statisticsRetention() } )}</P>
</LegalSection>

<LegalSection id="logs" title={m.privacy_logs_title()}>
    <P class="leading-7">{m.privacy_logs_text()}</P>

    <P class="leading-7">{m.privacy_logs_captcha()}</P>
</LegalSection>

<LegalSection id="sharing" title={m.privacy_sharing_title()}>
    <P class="leading-7">{m.privacy_sharing_text()}</P>
</LegalSection>

<LegalSection id="servers" title={m.privacy_server_title()}>
    <P class="leading-7">{m.privacy_server_text()}</P>

    <P class="leading-7">{m.privacy_server_links()}</P>
</LegalSection>

<LegalSection id="basis" title={m.privacy_basis_title()}>
    <P class="leading-7">{m.privacy_basis_consent()}</P>

    <P class="leading-7">{m.privacy_basis_text()}</P>
</LegalSection>

<LegalSection id="rights" title={m.privacy_rights_title()}>
    <P class="leading-7">
        {m.privacy_rights_text()}

        <LegalFact name="contact" />
    </P>

    <P class="leading-7">{isFrench ? m.privacy_rights_complaint_french() : m.privacy_rights_complaint()}</P>
</LegalSection>

<LegalSection title={m.legal_changes_title()}>
    <P class="leading-7">{m.legal_changes_text()}</P>
</LegalSection>
