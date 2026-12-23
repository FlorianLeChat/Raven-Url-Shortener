import type { ApiError } from "#lib/api/types.js";
import { UNSAFE_URL_CODE } from "#lib/config/safe-browsing.js";

/**
 * Tells whether the API refused an address because Google Safe Browsing suspects it, whatever the field it names.
 *
 * @param error Error body of the API.
 * @author Claude
 */
export const isSuspectedUrl = ( error: ApiError ): boolean =>
    Object.values( error.errors ?? {} ).flat().some( ( { code } ) => code === UNSAFE_URL_CODE );
