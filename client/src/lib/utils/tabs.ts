const TAB = "[role=tab]:not(:disabled)";

/**
 * Tab each key moves to, from the position of the focused one and the number of tabs. The arrows wrap around.
 *
 * @author Claude
 */
const MOVES: Record<string, ( position: number, count: number ) => number> = {
    ArrowRight: ( position, count ) => ( position + 1 ) % count,
    ArrowLeft: ( position, count ) => ( position - 1 + count ) % count,
    Home: () => 0,
    End: ( _position, count ) => count - 1
};

/**
 * Gives a Flowbite tab list the keyboard of a tab list, which the library leaves out: the Tab key stops on the chosen
 * tab only, and the arrows, Home and End choose another one. A key pressed with a modifier stays with the browser.
 *
 * @param list Element with the `tablist` role.
 * @returns Stops following the list.
 * @author Claude
 */
export const tabKeys = ( list: HTMLElement ): ( () => void ) =>
{
    const readTabs = () => [ ...list.querySelectorAll<HTMLElement>( TAB ) ];

    const markStop = (): void =>
    {
        const tabs = readTabs();
        const chosen = tabs.find( ( tab ) => tab.getAttribute( "aria-selected" ) === "true" ) ?? tabs[ 0 ];

        for ( const tab of tabs )
        {
            tab.tabIndex = tab === chosen ? 0 : -1;
        }
    };

    const move = ( event: KeyboardEvent ): void =>
    {
        const tabs = readTabs();
        const position = tabs.findIndex( ( tab ) => tab === event.target );
        const hasModifier = event.altKey || event.ctrlKey || event.metaKey || event.shiftKey;
        const target = MOVES[ event.key ]?.( position, tabs.length );

        if ( position === -1 || hasModifier || target === undefined )
        {
            return;
        }

        event.preventDefault();
        tabs[ target ].focus();
        tabs[ target ].click();
    };

    const observer = new MutationObserver( markStop );

    markStop();
    observer.observe( list, { subtree: true, childList: true, attributeFilter: [ "aria-selected" ] } );
    list.addEventListener( "keydown", move );

    return () =>
    {
        observer.disconnect();

        list.removeEventListener( "keydown", move );
    };
};
