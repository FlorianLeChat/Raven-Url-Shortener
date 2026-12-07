/**
 * Key of the stored theme, prefixed with the site name so it never meets the key of another site served from the
 * same origin. The inline script of `app.html` repeats it: that script runs before any module can be imported.
 *
 * @author Claude
 */
const STORAGE_KEY = "raven:theme";

/**
 * Light or dark theme of the site. The inline script of `app.html` applies the stored choice, or the system
 * preference, as a `light` or `dark` class before the first paint; this class reads it back once mounted and
 * saves the reader's later choices.
 *
 * @author Claude
 */
class Theme
{
    /** Whether the dark theme is active. */
    dark = $state( false );

    /**
     * Reads the theme the inline script applied. Call it from `onMount` only.
     */
    sync()
    {
        this.dark = document.documentElement.classList.contains( "dark" );
    }

    /**
     * Switches between light and dark, then remembers the choice. A storage the browser refuses (private
     * browsing, blocked cookies) only loses the memory of the choice: the theme still switches.
     */
    toggle()
    {
        this.dark = !this.dark;

        const name = this.dark ? "dark" : "light";
        const element = document.documentElement;

        element.classList.remove( "light", "dark" );
        element.classList.add( name );

        try
        {
            localStorage.setItem( STORAGE_KEY, name );
        }
        catch
        {
            return;
        }
    }
}

/**
 * Shared theme state.
 *
 * @author Claude
 */
export const theme = new Theme();
