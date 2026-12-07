/**
 * Colours of the keyword that opens a page title, such as the "Thank you!" above the results: orange for the way
 * in (the home page and the addresses), violet for what the reader reads or chooses carefully (the options and the
 * legal pages), rose for the thanks and the error page. Each tone is a solid colour, a shade darker in the light
 * theme so the large text keeps a 3:1 contrast on white. These hues belong to the keywords alone: red, green and
 * amber stay reserved for the states they mean.
 *
 * @author Claude
 */
export const KEYWORD_TONES = {
    sunrise: "text-orange-600 dark:text-orange-400",
    iris: "text-violet-600 dark:text-violet-400",
    rose: "text-pink-600 dark:text-pink-400"
} as const;

/**
 * Name of a keyword colour.
 *
 * @author Claude
 */
export type KeywordTone = keyof typeof KEYWORD_TONES;
