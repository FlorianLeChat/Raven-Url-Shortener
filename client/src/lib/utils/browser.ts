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
 * Saves a text or an image address as a file through a temporary link.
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
        URL.revokeObjectURL( href );
    }
};
