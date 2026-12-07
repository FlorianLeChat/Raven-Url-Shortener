<script lang="ts">
    /**
     * Legal notice page: the legal frame around its text.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import LegalNotice from "#lib/components/legal/LegalNotice.svelte";
    import LegalDocument from "#lib/components/legal/LegalDocument.svelte";
</script>

<LegalDocument keyword={m.legal_keyword()} title={m.legal_title()} lead={m.legal_lead()}>
    <LegalNotice />
</LegalDocument>
