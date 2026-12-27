import { createContext } from "svelte";

/**
 * Reads the warnings of the numbers of the settings form that contradict another one, keyed by the path of their
 * setting (see `findLimitWarnings`). The form gives it to its number fields.
 *
 * @author Claude
 */
export const [ getNumberWarnings, setNumberWarnings ] = createContext<() => Record<string, string>>();
