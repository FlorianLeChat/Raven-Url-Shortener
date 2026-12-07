<script lang="ts">
    /**
     * Privacy policy page: the legal frame around its text.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PrivacyPolicy from "#lib/components/legal/PrivacyPolicy.svelte";
    import LegalDocument from "#lib/components/legal/LegalDocument.svelte";
</script>

<LegalDocument keyword={m.privacy_keyword()} title={m.privacy_title()} lead={m.privacy_lead()}>
    <PrivacyPolicy />
</LegalDocument>
