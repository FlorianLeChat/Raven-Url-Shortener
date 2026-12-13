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
