/**
 * Time during which the focus given back to the button of a menu does not open it again, in milliseconds: Flowbite
 * opens a dropdown 200 ms after its button takes the focus.
 *
 * @author Claude
 */
const QUIET_TIME = 400;

/**
 * State of a Flowbite dropdown that the keyboard can drive to the end. Flowbite opens one as its button takes the focus
 * or the pointer, so Enter and Space could not open it again once closed, and closing it from inside dropped the focus
 * with the item. This state handles both: bind `isOpen` to the dropdown, give `id` and `toggle` to its button.
 *
 * @author Claude
 */
export class Menu
{
    /** Identifier of the button, which takes the focus back when the menu closes from inside. */
    readonly id: string;

    #open = $state( false );

    #quietUntil = 0;

    /**
     * Prepares a closed menu.
     *
     * @param id Identifier of the button of the menu.
     * @author Claude
     */
    constructor( id: string )
    {
        this.id = id;
    }

    /**
     * Whether the menu is open.
     *
     * @author Claude
     */
    get isOpen(): boolean
    {
        return this.#open;
    }

    set isOpen( next: boolean )
    {
        if ( next && performance.now() < this.#quietUntil )
        {
            return;
        }

        const holdsFocus = document.activeElement?.closest( "[popover]" ) !== null;

        if ( this.#open && !next && holdsFocus )
        {
            this.#quietUntil = performance.now() + QUIET_TIME;
            document.getElementById( this.id )?.focus();
        }

        this.#open = next;
    }

    /**
     * Opens or closes the menu when its button is pressed from the keyboard, whose clicks count no press of a pointer.
     *
     * @param event Click on the button.
     * @author Claude
     */
    toggle = ( event: MouseEvent ): void =>
    {
        if ( event.detail === 0 )
        {
            this.#quietUntil = 0;
            this.isOpen = !this.isOpen;
        }
    };
}
