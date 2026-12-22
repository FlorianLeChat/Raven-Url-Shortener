<script lang="ts">
    /**
     * Text of the privacy policy: who is responsible, what the browser keeps and the optional audience measurement,
     * whose opt-out sentence shows unless the administrator turned the analytics on without honouring Do Not Track,
     * what the server stores for a link, for its reminder address, for a report and for the statistics of a visit and
     * how long, the technical logs, who receives the data, the legal basis and the rights of the reader, with the
     * contact address of the legal notice.
     * Each fact follows the API: change this text when the API changes what it stores or how long it keeps it.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import LegalSection from "./LegalSection.svelte";
    import { LEGAL_FACTS } from "#lib/config/legal.js";
    import { access } from "#lib/state/access.svelte.js";
</script>

<LegalSection title={m.privacy_controller_title()}>
    <P class="leading-7">{m.privacy_controller_text()}</P>
</LegalSection>

<LegalSection title={m.privacy_browser_title()}>
    <P class="leading-7">{m.privacy_browser_text()}</P>

    <P class="leading-7">
        {m.privacy_browser_statistics()}

        {#if access.analytics?.respectDnt !== false}
            {m.privacy_browser_statistics_opt_out()}
        {/if}
    </P>
</LegalSection>

<LegalSection title={m.privacy_links_title()}>
    <P class="leading-7">{m.privacy_links_text()}</P>

    <P class="leading-7">{m.privacy_check_text()}</P>

    <P class="leading-7">{m.privacy_retention_text()}</P>
</LegalSection>

<LegalSection title={m.privacy_reminder_title()}>
    <P class="leading-7">{m.privacy_reminder_text()}</P>

    <P class="leading-7">{m.privacy_reminder_retention()}</P>
</LegalSection>

<LegalSection title={m.privacy_reports_title()}>
    <P class="leading-7">{m.privacy_reports_text()}</P>

    <P class="leading-7">{m.privacy_reports_retention()}</P>
</LegalSection>

<LegalSection title={m.privacy_trust_title()}>
    <P class="leading-7">{m.privacy_trust_text()}</P>
</LegalSection>

<LegalSection title={m.privacy_visits_title()}>
    <P class="leading-7">{m.privacy_visits_text()}</P>
</LegalSection>

<LegalSection title={m.privacy_logs_title()}>
    <P class="leading-7">{m.privacy_logs_text()}</P>

    <P class="leading-7">{m.privacy_logs_captcha()}</P>
</LegalSection>

<LegalSection title={m.privacy_sharing_title()}>
    <P class="leading-7">{m.privacy_sharing_text()}</P>
</LegalSection>

<LegalSection title={m.privacy_basis_title()}>
    <P class="leading-7">{m.privacy_basis_consent()}</P>

    <P class="leading-7">{m.privacy_basis_text()}</P>
</LegalSection>

<LegalSection title={m.privacy_rights_title()}>
    <P class="leading-7">
        {m.privacy_rights_text()}

        <A class="font-medium text-primary-700 dark:text-primary-400" href={`mailto:${ LEGAL_FACTS.contact }`}>
            {LEGAL_FACTS.contact}
        </A>
    </P>

    <P class="leading-7">{m.privacy_rights_complaint()}</P>
</LegalSection>

<LegalSection title={m.legal_changes_title()}>
    <P class="leading-7">{m.legal_changes_text()}</P>
</LegalSection>
