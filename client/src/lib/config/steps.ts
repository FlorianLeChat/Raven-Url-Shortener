import * as m from "#lib/locales/messages.js";

/**
 * Step of a page walked through in order, with the label of its part of the progress bar.
 *
 * @author Claude
 */
export type StepItem = { id: string; label: () => string };

/**
 * Steps of the shortener.
 *
 * @author Claude
 */
export const SHORTENER_STEPS: StepItem[] = [
    { id: "addresses", label: m.steps_addresses },
    { id: "options", label: m.steps_options },
    { id: "results", label: m.steps_results }
];

/**
 * Steps of the setup page of a new instance.
 *
 * @author Claude
 */
export const SETUP_STEPS: StepItem[] = [
    { id: "token", label: m.setup_step_token },
    { id: "features", label: m.setup_step_features },
    { id: "settings", label: m.setup_step_settings },
    { id: "key", label: m.setup_step_key }
];
