import type { ManageEntry } from "#lib/utils/history.js";
import type { Step } from "#lib/state/shortener.svelte.js";

declare global {
    namespace App {
        /**
         * State of a shallow history entry: the step of the shortener, or the screen of the management page.
         *
         * @author Claude
         */
        interface PageState
        {
            step?: Exclude<Step, "addresses">;
            manage?: ManageEntry;
        }
    }
}

export {};
