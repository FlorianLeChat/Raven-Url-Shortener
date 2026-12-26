import { celebrate } from "./celebrate.js";
import { recordResults } from "./history.js";
import { shortener } from "#lib/state/shortener.svelte.js";

/**
 * Creates the links and, when every one was created, throws confetti from the button that was pressed. Links carrying
 * secrets shown once wait for their download instead, which the results celebrate.
 *
 * @param origin Box of the button, read before the call since the button leaves the page with its step.
 * @author Claude
 */
export const createLinks = async ( origin: DOMRect ): Promise<void> =>
{
    await shortener.submit();
    recordResults();

    if ( shortener.hasCreatedAll && !shortener.hasUnsavedSecrets )
    {
        await celebrate( origin );
    }
};
