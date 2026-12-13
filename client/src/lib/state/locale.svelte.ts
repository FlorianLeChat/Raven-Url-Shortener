import { getLocale, setLocale, getTextDirection, overwriteGetLocale, type Locale } from "#lib/locales/runtime.js";

/**
 * Language of the interface, held in a rune so that every message, date and number written in the page follows it.
 * Paraglide reads the locale through `getLocale()` at each call: once overwritten to read this state, a message
 * rendered in a template or a derived value is tracked like any other state and rewrites itself when the reader
 * changes the language. The page never reloads, so a form being filled in, the secrets of the results and the key of
 * the management page survive the change.
 *
 * @author Claude
 */
class InterfaceLocale
{
    /** Language the page is written in. */
    current = $state<Locale>( getLocale() );

    /**
     * Writes the page in another language and remembers the choice through the strategies of Paraglide. The `lang`
     * and `dir` attributes of the root element follow, so assistive technologies read the new text in its language.
     *
     * @param next Language chosen by the reader.
     */
    change( next: Locale )
    {
        void setLocale( next, { reload: false } );

        this.current = next;
        document.documentElement.lang = next;
        document.documentElement.dir = getTextDirection( next );
    }
}

/**
 * Shared language state.
 *
 * @author Claude
 */
export const locale = new InterfaceLocale();

overwriteGetLocale( () => locale.current );
