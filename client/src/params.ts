import { defineParams } from "@sveltejs/kit/params";

const MAX_IDENTIFIER_LENGTH = 50;
const IDENTIFIER_PATTERN = /^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/;

/**
 * Tells whether a value can name a link in the API: a slug, letters and digits in groups joined by single dashes, of
 * 50 characters at most. The UUID of a link follows the same grammar, so it passes too. It lives here, with no import
 * of the application, because the build loads this file with Node alone, before Vite resolves any module.
 *
 * @param value Slug or UUID, such as a custom slug typed by the reader or the last segment of a short link.
 * @author Claude
 */
export const isLinkIdentifier = ( value: string ): boolean =>
    IDENTIFIER_PATTERN.test( value ) && value.length <= MAX_IDENTIFIER_LENGTH;

/**
 * Matchers of the route parameters. `identifier` is the UUID or the slug of a short link: a path segment that cannot
 * name a link falls through to the error page without a request to the API.
 *
 * @author Claude
 */
export const params = defineParams( {
    identifier: ( param ) => ( isLinkIdentifier( param ) ? param : undefined )
} );
