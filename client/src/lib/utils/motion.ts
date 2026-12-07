import { prefersReducedMotion } from "svelte/motion";

/**
 * Kind of change a view transition animates. `app.css` gives each kind its own animation through the
 * `data-transition` attribute of the root element: a navigation lifts the old page away and raises the new one,
 * a theme switch keeps the browser's crossfade.
 *
 * @author Claude
 */
type TransitionKind = "page" | "theme";

/**
 * Runs a change of the page inside a view transition, so the browser animates from the old state to the new one.
 * A browser without the API, or a reader who asked the system to reduce motion, gets the change at once: this is
 * the only place that choice is made, so the stylesheet never repeats it. The returned promise settles once the
 * old state is captured, which is the moment SvelteKit may swap a page in `onNavigate`.
 *
 * @param kind Kind of change, written on the root element for the length of the transition.
 * @param update Change to animate; the transition waits for the promise it returns.
 * @returns A promise settled once the old state is captured, or at once without a transition.
 * @author Claude
 */
export const runViewTransition = ( kind: TransitionKind, update: () => void | Promise<void> ): Promise<void> =>
{
    const canTransition = typeof document.startViewTransition === "function" && !prefersReducedMotion.current;

    if ( !canTransition )
    {
        void update();

        return Promise.resolve();
    }

    const root = document.documentElement;

    root.dataset.transition = kind;

    return new Promise( ( captured ) =>
    {
        const transition = document.startViewTransition( async () =>
        {
            captured();
            await update();
        } );

        void transition.finished.finally( () => delete root.dataset.transition );
    } );
};
