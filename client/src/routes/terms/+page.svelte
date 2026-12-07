<script lang="ts">
    /**
     * Terms of use page: the legal frame around its text.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import TermsOfUse from "#lib/components/legal/TermsOfUse.svelte";
    import LegalDocument from "#lib/components/legal/LegalDocument.svelte";
</script>

<LegalDocument keyword={m.terms_keyword()} title={m.terms_title()} lead={m.terms_lead()}>
    <TermsOfUse />
</LegalDocument>
