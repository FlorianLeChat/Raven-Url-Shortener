import type { IconName } from "./icons.js";
import * as m from "#lib/locales/messages.js";
import type { ReviewStatus, LinkStateFilter } from "#lib/api/types.js";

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

/**
 * States the administrator can narrow the search of the links to, in the order of the list.
 *
 * @author Claude
 */
export const LINK_STATE_FILTERS: { value: LinkStateFilter; label: () => string }[] = [
    { value: "", label: m.manage_filter_all },
    { value: "reported", label: m.manage_filter_reported },
    { value: "disabled", label: m.manage_filter_disabled },
    { value: "expired", label: m.manage_filter_expired },
    { value: "trusted", label: m.manage_filter_trusted },
    { value: "protected", label: m.manage_filter_protected }
];

/**
 * Decision an administrator can take on a report or on a trust request: its button, the question that asks once more,
 * what the API receives, and the line telling the outcome. `scanNote` says what a decision that keeps the link changes
 * for the daily Safe Browsing check, on a report that check opened.
 *
 * @author Claude
 */
export type ReviewDecision = {
    label: () => string;
    question: ( inputs: { slug: string } ) => string;
    scanNote?: () => string;
    done: ( inputs: { slug: string } ) => string;
    status: ReviewStatus;
    trusted: boolean;
    icon: IconName;
    destructive?: boolean;
};

/**
 * Decisions on a report: the link stays, stays and skips the warning page from now on, or is disabled.
 *
 * @author Claude
 */
export const REPORT_DECISIONS: ReviewDecision[] = [
    {
        label: m.manage_reviews_keep,
        question: m.manage_reviews_keep_question,
        scanNote: m.manage_reviews_keep_scan,
        done: m.manage_reviews_keep_done,
        status: "rejected",
        trusted: false,
        icon: "check"
    },
    {
        label: m.manage_reviews_keep_trust,
        question: m.manage_reviews_keep_trust_question,
        scanNote: m.manage_reviews_keep_trust_scan,
        done: m.manage_reviews_keep_trust_done,
        status: "rejected",
        trusted: true,
        icon: "shield"
    },
    {
        label: m.manage_reviews_disable,
        question: m.manage_reviews_disable_question,
        done: m.manage_reviews_disable_done,
        status: "accepted",
        trusted: false,
        icon: "lock",
        destructive: true
    }
];

/**
 * Decisions on a trust request: the visitors of the link skip the warning page, or keep it.
 *
 * @author Claude
 */
export const TRUST_DECISIONS: ReviewDecision[] = [
    {
        label: m.manage_reviews_trust_link,
        question: m.manage_reviews_trust_question,
        done: m.manage_reviews_trust_done,
        status: "accepted",
        trusted: true,
        icon: "shield"
    },
    {
        label: m.manage_reviews_refuse,
        question: m.manage_reviews_refuse_question,
        done: m.manage_reviews_refuse_done,
        status: "rejected",
        trusted: false,
        icon: "close"
    }
];
