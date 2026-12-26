/**
 * Longest the API may take to answer a reading, in milliseconds. Past it the request counts as unanswered, so a silent
 * server ends in a message and a way to try again instead of a spinner that never stops.
 *
 * @author Claude
 */
export const READ_TIMEOUT = 15_000;

/**
 * Longest the API may take to answer a change, in milliseconds. The API may reach a target address, a webhook, an MQTT
 * broker or a mail server before it answers, so a change gets more time than a reading.
 *
 * @author Claude
 */
export const WRITE_TIMEOUT = 60_000;
