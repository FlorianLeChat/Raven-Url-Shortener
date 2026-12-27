import { tick } from "svelte";
import type { Attachment } from "svelte/attachments";

/**
 * Copies a text to the clipboard.
 *
 * @param text Text to copy.
 * @returns Whether the browser accepted the copy.
 * @author Claude
 */
export const copyText = async ( text: string ): Promise<boolean> =>
{
    try
    {
        await navigator.clipboard.writeText( text );

        return true;
    }
    catch
    {
        return false;
    }
};

/**
 * Saves a text or an image address as a file through a temporary link. The address of a text is revoked once the
 * click has been handled: revoked at once, Safari and older Firefox start a download that fails.
 *
 * @param fileName Name proposed to the reader.
 * @param content Text of the file, or a `data:` address already holding the file.
 * @author Claude
 */
export const downloadFile = ( fileName: string, content: string ) =>
{
    const isDataUrl = content.startsWith( "data:" );
    const href = isDataUrl ? content : URL.createObjectURL( new Blob( [ content ], { type: "text/plain;charset=utf-8" } ) );
    const anchor = document.createElement( "a" );

    anchor.href = href;
    anchor.download = fileName;
    anchor.click();

    if ( !isDataUrl )
    {
        setTimeout( () => URL.revokeObjectURL( href ), 0 );
    }
};

/**
 * Tells whether the browser can hand a link to the share sheet of the operating system.
 *
 * @param url Link to share.
 * @author Claude
 */
export const canShareNatively = ( url: string ): boolean => "canShare" in navigator && navigator.canShare( { url } );

/**
 * Opens the share sheet of the operating system on a link. Closing the sheet without sharing rejects the promise
 * of the browser, which is no error for the reader, so it is ignored.
 *
 * @param url Link to share.
 * @author Claude
 */
export const shareNatively = ( url: string ): Promise<void> => navigator.share( { url } ).catch( () => undefined );

/**
 * Lets Escape answer a question asked in place as its cancel button does, while the focus is in it.
 *
 * @param cancel Drops the question.
 * @returns Attachment of the element that holds the question.
 * @author Claude
 */
export const onEscape = ( cancel: () => void ): Attachment<HTMLElement> => ( node ) =>
{
    const close = ( event: KeyboardEvent ): void =>
    {
        if ( event.key === "Escape" )
        {
            event.stopPropagation();
            cancel();
        }
    };

    node.addEventListener( "keydown", close );

    return () => node.removeEventListener( "keydown", close );
};

/**
 * Moves the focus to an element once the page shows a change that removed the control the reader pressed.
 *
 * @param id Identifier of the element.
 * @author Claude
 */
export const focusAfterUpdate = async ( id: string ): Promise<void> =>
{
    await tick();
    document.getElementById( id )?.focus();
};

/**
 * Gives the focus back to a button once its request failed: the browser drops it while the button is disabled. A
 * reader who sent the form from a field, or went elsewhere meanwhile, keeps their place.
 *
 * @param id Identifier of the button.
 * @author Claude
 */
export const restoreFocus = async ( id: string ): Promise<void> =>
{
    await tick();

    if ( document.activeElement === document.body )
    {
        document.getElementById( id )?.focus();
    }
};
