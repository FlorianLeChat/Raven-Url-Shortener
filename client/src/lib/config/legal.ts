import { resolve } from "$app/paths";
import * as m from "#lib/locales/messages.js";

/**
 * The three legal documents of the site, in the order the footer and the legal pages list them: the path of
 * each page and the message naming it.
 *
 * @author Claude
 */
export const LEGAL_DOCUMENTS = [
    { path: resolve( "/legal" ), label: m.legal_title },
    { path: resolve( "/terms" ), label: m.terms_title },
    { path: resolve( "/privacy" ), label: m.privacy_title }
];

/**
 * Section of the privacy policy listing the links the visitor trusts, where the footer leads.
 *
 * @author Claude
 */
export const TRUSTED_LINKS_ID = "trusted-links";

/**
 * Day the legal documents in force were last changed, as an ISO date. The legal pages print it, and the consent
 * stored in the browser holds it: changing any of the three documents means moving this date, so every reader
 * accepts the new text before creating links again.
 *
 * @author Claude
 */
export const LEGAL_VERSION = "2026-12-23";

/**
 * Developer of Raven Url Shortener and their website, credited in the footer as on the Next.js site.
 *
 * @author Claude
 */
export const AUTHOR = { name: "Florian Trayon", url: "https://www.florian-trayon.fr/" };

/**
 * Facts of the legal pages: the publisher of the site, also its data controller, the address readers write to
 * about the site and their personal data, the company hosting it and the city whose courts settle a dispute
 * about the terms of use.
 *
 * @author Claude
 */
export const LEGAL_FACTS = {
    publisher: AUTHOR.name,
    contact: "contact@florian-dev.fr",
    host: "OVH, 2 rue Kellermann, 59100 Roubaix, France",
    jurisdiction: "Nice"
};

/**
 * Home page of ALTCHA, the anti-robot check the footer names when it is enabled.
 *
 * @author Claude
 */
export const ALTCHA_URL = "https://altcha.org/";
