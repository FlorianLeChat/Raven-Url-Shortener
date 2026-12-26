/**
 * Message the management page sends to the tab that opened it, to ask for the key of the link.
 *
 * @author Claude
 */
const REQUEST = "raven:key-request";

/**
 * Opens the management page of a link in a new tab and hands it the key it asks for, from memory to memory: the key
 * goes neither into the address nor into the storage of the browser. Only the tab opened here gets an answer, once, and
 * only while it shows a page of this site.
 *
 * @param address Address of the management page, naming the link.
 * @param key Management key of the link.
 * @returns Whether the browser opened the tab.
 * @author Claude
 */
export const openWithKey = ( address: string, key: string ): boolean =>
{
    const tab = window.open( address, "_blank" );

    if ( tab === null )
    {
        return false;
    }

    const answer = ( event: MessageEvent ): void =>
    {
        const isRequest = event.source === tab && event.origin === window.location.origin && event.data === REQUEST;

        if ( isRequest )
        {
            window.removeEventListener( "message", answer );
            tab.postMessage( { key }, window.location.origin );
        }
    };

    window.addEventListener( "message", answer );

    return true;
};

/**
 * Asks the tab that opened this page for the key of the link it leads to. A page opened any other way gets no answer.
 * The tie between the two tabs is cut once the key is received.
 *
 * @param onkey Called with the key.
 * @returns Stops waiting for the answer.
 * @author Claude
 */
export const requestKey = ( onkey: ( key: string ) => void ): ( () => void ) =>
{
    const opener = window.opener as Window | null;

    const receive = ( event: MessageEvent<{ key?: unknown } | null> ): void =>
    {
        const isAnswer = event.source === opener && event.origin === window.location.origin;
        const key = isAnswer ? event.data?.key : undefined;

        if ( typeof key === "string" )
        {
            window.removeEventListener( "message", receive );
            window.opener = null;
            onkey( key );
        }
    };

    if ( opener !== null )
    {
        window.addEventListener( "message", receive );
        opener.postMessage( REQUEST, window.location.origin );
    }

    return () => window.removeEventListener( "message", receive );
};
