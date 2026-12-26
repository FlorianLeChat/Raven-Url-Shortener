/**
 * Classes of a call-to-action button, added to a primary Flowbite `Button` with the `shadow` prop, as the Next.js
 * site gave its main buttons the HeroUI `shadow` variant. Flowbite casts a large primary-500 shadow at half
 * strength; the dark theme lifts it to primary-500 at 40%, since the primary-800 shadow Flowbite picks there
 * vanishes on the zinc-950 page. On hover the button rises 2px and its glow widens, then settles back when pressed.
 * A disabled button loses both, so a step that cannot go on yet does not invite a click.
 *
 * @author Claude
 */
export const GLOW_BUTTON = [
    "transition-[translate,box-shadow,background-color] duration-200 ease-rise dark:shadow-primary-500/40",
    "not-disabled:hover:shadow-xl not-disabled:hover:shadow-primary-500/60 dark:not-disabled:hover:shadow-primary-500/50",
    "motion-safe:not-disabled:hover:-translate-y-0.5 motion-safe:not-disabled:active:translate-y-0",
    "disabled:shadow-none"
].join( " " );

/**
 * Classes of a button repeated in many rows, such as the one putting a row back to its defaults, added to an xs
 * alternative Flowbite `Button`: muted text without a frame, its icon on the edge of the text above, so the fields of
 * the row stay ahead of it.
 *
 * @author Claude
 */
export const QUIET_BUTTON = "border-0 bg-transparent px-0 text-zinc-600 hover:bg-transparent dark:bg-transparent dark:text-zinc-400 dark:hover:bg-transparent";

/**
 * Classes of the button of an action that destroys something for good, deleting a link or revoking a key, added to an
 * alternative Flowbite `Button` or a dropdown item: red text on the neutral fill, so it stands apart from the actions
 * beside it that can be undone. A filled red button would outweigh the rest of the row.
 *
 * @author Claude
 */
export const DANGER_BUTTON = "text-red-700 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300";
