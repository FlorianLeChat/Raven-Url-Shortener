<script lang="ts">
    /**
     * Text of the terms of use: the service, what is forbidden, moderation, link management and lifetime,
     * the servers other people host, liability and the applicable law, with the city whose courts settle a dispute.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import Li from "flowbite-svelte/Li.svelte";
    import * as m from "#lib/locales/messages.js";
    import List from "flowbite-svelte/List.svelte";
    import LegalSection from "./LegalSection.svelte";
    import { LEGAL_FACTS } from "#lib/config/legal.js";

    const rules = $derived( [
        m.terms_rule_phishing(),
        m.terms_rule_malware(),
        m.terms_rule_illegal(),
        m.terms_rule_spam(),
        m.terms_rule_bypass()
    ] );

    const lawText = $derived( m.terms_law_text( { jurisdiction: LEGAL_FACTS.jurisdiction } ) );
</script>

<LegalSection title={m.terms_service_title()}>
    <P class="leading-7">{m.terms_service_text()}</P>
</LegalSection>

<LegalSection title={m.terms_rules_title()}>
    <P class="leading-7">{m.terms_rules_intro()}</P>

    <List class="grid gap-1.5 ps-5 leading-7" position="outside">
        {#each rules as rule ( rule )}
            <Li>{rule}</Li>
        {/each}
    </List>
</LegalSection>

<LegalSection title={m.terms_moderation_title()}>
    <P class="leading-7">{m.terms_moderation_text()}</P>
</LegalSection>

<LegalSection title={m.terms_management_title()}>
    <P class="leading-7">{m.terms_management_text()}</P>
</LegalSection>

<LegalSection title={m.terms_lifetime_title()}>
    <P class="leading-7">{m.terms_lifetime_text()}</P>
</LegalSection>

<LegalSection title={m.terms_server_title()}>
    <P class="leading-7">{m.terms_server_text()}</P>
</LegalSection>

<LegalSection title={m.terms_liability_title()}>
    <P class="leading-7">{m.terms_liability_text()}</P>
</LegalSection>

<LegalSection title={m.terms_law_title()}>
    <P class="leading-7">{lawText}</P>
</LegalSection>

<LegalSection title={m.legal_changes_title()}>
    <P class="leading-7">{m.legal_changes_text()}</P>
</LegalSection>
