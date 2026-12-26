<script lang="ts">
    /**
     * Text of the terms of use, opened by an index of its sections: the service, what is forbidden, moderation, link management and lifetime,
     * the servers other people host, liability and the applicable law, with the country and the city whose courts settle
     * a dispute once the administrator named them.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import Li from "flowbite-svelte/Li.svelte";
    import * as m from "#lib/locales/messages.js";
    import List from "flowbite-svelte/List.svelte";
    import LegalFact from "./LegalFact.svelte";
    import LegalIndex from "./LegalIndex.svelte";
    import LegalSection from "./LegalSection.svelte";
    import { siteLegal } from "#lib/state/site-legal.svelte.js";
    import { keyGrace, keyValidity, unvisitedRetention } from "#lib/utils/limits.js";

    const rules = $derived( [
        m.terms_rule_phishing(),
        m.terms_rule_malware(),
        m.terms_rule_illegal(),
        m.terms_rule_spam(),
        m.terms_rule_bypass()
    ] );

    const sections = [
        { id: "service", title: m.terms_service_title },
        { id: "rules", title: m.terms_rules_title },
        { id: "moderation", title: m.terms_moderation_title },
        { id: "management", title: m.terms_management_title },
        { id: "lifetime", title: m.terms_lifetime_title },
        { id: "server", title: m.terms_server_title },
        { id: "liability", title: m.terms_liability_title },
        { id: "law", title: m.terms_law_title },
        { id: "changes", title: m.legal_changes_title }
    ];

    const unvisited = $derived( unvisitedRetention() );
    const jurisdiction = $derived( siteLegal.facts?.jurisdiction ?? "" );
</script>

<LegalIndex {sections} />

<LegalSection id="service" title={m.terms_service_title()}>
    <P class="leading-7">{m.terms_service_text()}</P>
</LegalSection>

<LegalSection id="rules" title={m.terms_rules_title()}>
    <P class="leading-7">{m.terms_rules_intro()}</P>

    <List class="grid gap-1.5 ps-5 leading-7" position="outside">
        {#each rules as rule ( rule )}
            <Li>{rule}</Li>
        {/each}
    </List>
</LegalSection>

<LegalSection id="moderation" title={m.terms_moderation_title()}>
    <P class="leading-7">{m.terms_moderation_text()}</P>
</LegalSection>

<LegalSection id="management" title={m.terms_management_title()}>
    <P class="leading-7">{m.terms_management_text( { validity: keyValidity(), grace: keyGrace() } )}</P>
</LegalSection>

<LegalSection id="lifetime" title={m.terms_lifetime_title()}>
    <P class="leading-7">
        {unvisited === null ? m.terms_lifetime_text_unlimited() : m.terms_lifetime_text( { delay: unvisited } )}
    </P>
</LegalSection>

<LegalSection id="server" title={m.terms_server_title()}>
    <P class="leading-7">{m.terms_server_text()}</P>
</LegalSection>

<LegalSection id="liability" title={m.terms_liability_title()}>
    <P class="leading-7">{m.terms_liability_text()}</P>
</LegalSection>

<LegalSection id="law" title={m.terms_law_title()}>
    <P class="leading-7">
        {m.terms_law_country()}

        <LegalFact name="country" />
    </P>

    <P class="leading-7">
        {jurisdiction === "" ? m.terms_law_courts() : m.terms_law_courts_city( { jurisdiction } )}
    </P>
</LegalSection>

<LegalSection id="changes" title={m.legal_changes_title()}>
    <P class="leading-7">{m.legal_changes_text()}</P>
</LegalSection>
