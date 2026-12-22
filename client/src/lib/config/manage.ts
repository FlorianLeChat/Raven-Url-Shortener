/**
 * Length of the reason of a trust request the API accepts, in characters.
 *
 * @author Claude
 */
export const TRUST_REASON_LENGTH = { min: 10, max: 500 };

/**
 * Days before the expiration of an API key from which the management page warns about it and offers to replace it,
 * as the API sends its first `link.api_key_expiring` event.
 *
 * @author Claude
 */
export const API_KEY_WARNING_DAYS = 7;

/**
 * Identifier of the region showing the keys issued during the session, which takes the focus after a detachment.
 *
 * @author Claude
 */
export const ISSUED_KEYS_ID = "issued-keys";
