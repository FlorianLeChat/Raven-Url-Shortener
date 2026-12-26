import { createContext } from "svelte";
import type { SvelteMap } from "svelte/reactivity";

/**
 * Numbers of the settings form that lie out of their range, keyed by the path of their setting, with the message that
 * says so. The form gives it to its number fields, which keep it up to date while they are on the page: the numbers an
 * option hides while it is off are left to the API.
 *
 * @author Claude
 */
export const [ getNumberProblems, setNumberProblems ] = createContext<SvelteMap<string, string>>();
