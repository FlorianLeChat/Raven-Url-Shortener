import { resolve } from "$app/paths";
import * as m from "#lib/locales/messages.js";
import type { LegalSettings, PrivacySettings } from "#lib/api/types.js";

/**
 * The three legal documents of the site, in the order the footer and the legal pages list them: the path of
 * each page, the message naming it and the short name it takes in the footer and beside the consent.
 *
 * @author Claude
 */
export const LEGAL_DOCUMENTS = [
    { path: resolve( "/legal" ), label: m.legal_title, shortLabel: m.legal_title },
    { path: resolve( "/terms" ), label: m.terms_title, shortLabel: m.footer_terms },
    { path: resolve( "/privacy" ), label: m.privacy_title, shortLabel: m.footer_privacy }
];

/**
 * Section of the privacy policy listing the links the visitor trusts, where the footer leads.
 *
 * @author Claude
 */
export const TRUSTED_LINKS_ID = "trusted-links";

/**
 * Section of the help page for the administrators, where the management page leads.
 *
 * @author Claude
 */
export const ADMIN_HELP_ID = "admin";

/**
 * Identifier of the checkbox accepting the legal documents, which the create button leads to while it is not ticked.
 *
 * @author Claude
 */
export const CONSENT_ID = "legal-consent";

/**
 * Day the legal documents in force were last changed, as an ISO date. The legal pages print it, and the consent
 * stored in the browser holds it: changing any of the three documents means moving this date, so every reader
 * accepts the new text before creating links again.
 *
 * @author Claude
 */
export const LEGAL_VERSION = "2026-12-26";

/**
 * Developer of Raven Url Shortener and their website, credited in the footer as on the Next.js site.
 *
 * @author Claude
 */
export const AUTHOR = { name: "Florian Trayon", url: "https://www.florian-trayon.fr/" };

/**
 * Facts of the legal pages on an instance whose administrator gave none, as a new one starts.
 *
 * @author Claude
 */
export const EMPTY_LEGAL_FACTS: LegalSettings = { publisher: "", contact: "", host: "", country: "", jurisdiction: "" };

/**
 * Privacy settings of an instance whose administrator declared nothing, as a new one starts: its logs are masked.
 *
 * @author Claude
 */
export const DEFAULT_PRIVACY: PrivacySettings = {
    hostedInEurope: false,
    gdpr: false,
    fullIpAddresses: false,
    logMasking: "full"
};
