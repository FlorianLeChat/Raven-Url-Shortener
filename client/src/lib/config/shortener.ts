import * as m from "#lib/locales/messages.js";
import type { LinkEvent } from "#lib/api/types.js";
import { describeSlugProblem } from "#lib/utils/limits.js";
import type { RowProblem } from "#lib/state/shortener.svelte.js";

/**
 * Password length the API accepts, counted in UTF-8 bytes as bcrypt reads them.
 *
 * @author Claude
 */
export const PASSWORD_BYTES = { min: 8, max: 72 };

/**
 * Visit limit range the API accepts.
 *
 * @author Claude
 */
export const MAX_VISITS_RANGE = { min: 1, max: 1_000_000 };

/**
 * Quick durations offered for the expiration date, in days from now.
 *
 * @author Claude
 */
export const EXPIRATION_PRESETS = [
    { days: 1, label: m.options_expiration_preset_day },
    { days: 7, label: m.options_expiration_preset_week },
    { days: 30, label: m.options_expiration_preset_month },
    { days: 182, label: m.options_expiration_preset_half_year },
    { days: 365, label: m.options_expiration_preset_year }
];

/**
 * Events a webhook or an MQTT broker can receive, in the order the form lists them.
 *
 * @author Claude
 */
export const LINK_EVENTS: { value: LinkEvent; label: () => string }[] = [
    { value: "link.visited", label: m.options_event_visited },
    { value: "link.max_visits_reached", label: m.options_event_max_visits_reached },
    { value: "link.updated", label: m.options_event_updated },
    { value: "link.deleted", label: m.options_event_deleted },
    { value: "link.expiring", label: m.options_event_expiring },
    { value: "link.expired", label: m.options_event_expired },
    { value: "link.api_key_expiring", label: m.options_event_api_key_expiring },
    { value: "link.api_key_expired", label: m.options_event_api_key_expired },
    { value: "link.trusted", label: m.options_event_trusted },
    { value: "link.report_reviewed", label: m.options_event_report_reviewed }
];

/**
 * Identifiers of the field of the management key the reader already holds, and of the button that changes it once
 * recognized, which the create button leads to while that key holds the links back.
 *
 * @author Claude
 */
export const EXISTING_KEY_IDS = { field: "existing-key", change: "existing-key-change" };

/**
 * Longest reminder address the API accepts, in characters.
 *
 * @author Claude
 */
export const REMINDER_EMAIL_MAX_LENGTH = 100;

/**
 * What to fix for each problem of an address or of its slug, under the row of the first step and under a failed link.
 *
 * @author Claude
 */
export const ADDRESS_PROBLEMS: Record<RowProblem, () => string> = {
    empty: m.addresses_problem_empty,
    domain: m.addresses_problem_domain,
    scheme: m.addresses_problem_scheme,
    invalid: m.addresses_problem_invalid,
    self: m.addresses_problem_self,
    slug: describeSlugProblem,
    taken: m.addresses_problem_taken
};
