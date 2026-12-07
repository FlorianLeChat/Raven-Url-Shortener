import type { Reroute } from "@sveltejs/kit/hooks";
import { deLocalizeUrl } from "#lib/locales/runtime.js";

/**
 * Strips the locale from the URL so that every localized path resolves to
 * the same route.
 */
export const reroute: Reroute = ( { url } ) =>
{
    return deLocalizeUrl( url ).pathname;
};
