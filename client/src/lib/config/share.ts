import type { BrandName } from "./brands.js";

/**
 * Network a short link can be shared on: its mark, its name, which is a brand and stays untranslated, and the
 * address of its own share page, prefilled with the short link alone, never with its target.
 *
 * @author Claude
 */
export type ShareTarget = { brand: BrandName; name: string; href: ( url: string ) => string };

/**
 * Networks of the share menu, in the order it lists them. Each one is a plain link to the share page of the
 * network, so nothing is loaded from it before the reader picks it. Mastodon goes through the instance picker of
 * joinmastodon.org, which keeps the text in the fragment of the address, out of reach of its server.
 *
 * @author Claude
 */
export const SHARE_TARGETS: ShareTarget[] = [
    { brand: "x", name: "X", href: ( url ) => `https://x.com/intent/post?url=${ encodeURIComponent( url ) }` },
    {
        brand: "facebook",
        name: "Facebook",
        href: ( url ) => `https://www.facebook.com/sharer/sharer.php?u=${ encodeURIComponent( url ) }`
    },
    {
        brand: "linkedin",
        name: "LinkedIn",
        href: ( url ) => `https://www.linkedin.com/sharing/share-offsite/?url=${ encodeURIComponent( url ) }`
    },
    {
        brand: "bluesky",
        name: "Bluesky",
        href: ( url ) => `https://bsky.app/intent/compose?text=${ encodeURIComponent( url ) }`
    },
    {
        brand: "mastodon",
        name: "Mastodon",
        href: ( url ) => `https://share.joinmastodon.org/#text=${ encodeURIComponent( url ) }`
    },
    { brand: "whatsapp", name: "WhatsApp", href: ( url ) => `https://wa.me/?text=${ encodeURIComponent( url ) }` },
    {
        brand: "telegram",
        name: "Telegram",
        href: ( url ) => `https://t.me/share/url?url=${ encodeURIComponent( url ) }`
    }
];

/**
 * Address of a new email in the reader's mail application, with the short link as its body.
 *
 * @param url Short link to share.
 * @author Claude
 */
export const emailShareUrl = ( url: string ): string => `mailto:?body=${ encodeURIComponent( url ) }`;
