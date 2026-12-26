/**
 * Storage key of the addresses typed in the shortener.
 *
 * @author Claude
 */
const STORAGE_KEY = "raven:address-draft";

/**
 * Address of the draft: what the reader typed, and nothing the API answered about it.
 *
 * @author Claude
 */
type DraftRow = { url: string; slug: string };

/**
 * Addresses and custom slugs typed in the shortener, with the text left in the field above the list. It never holds an
 * option, since these carry passwords and keys.
 *
 * @author Claude
 */
export type AddressDraft = { rows: DraftRow[]; text: string };

/**
 * Tells whether a stored value is a row of the draft.
 *
 * @param value Value read from the storage, which anyone can edit.
 * @author Claude
 */
const isDraftRow = ( value: unknown ): value is DraftRow =>
{
    const row = value as Partial<DraftRow> | null;

    return typeof row?.url === "string" && typeof row.slug === "string";
};

/**
 * Keeps the draft in this tab until it is closed, or erases it once nothing is left to keep. Nothing is kept when the
 * browser refuses the storage.
 *
 * @param draft Addresses to keep.
 * @author Claude
 */
export const writeAddressDraft = ( draft: AddressDraft ): void =>
{
    try
    {
        if ( draft.rows.length === 0 && draft.text === "" )
        {
            sessionStorage.removeItem( STORAGE_KEY );

            return;
        }

        sessionStorage.setItem( STORAGE_KEY, JSON.stringify( draft ) );
    }
    catch
    {
        return;
    }
};

/**
 * Reads the draft this tab kept. A storage the browser refuses, or a value of another shape, reads as an empty draft.
 *
 * @author Claude
 */
export const readAddressDraft = (): AddressDraft =>
{
    try
    {
        const stored = JSON.parse( sessionStorage.getItem( STORAGE_KEY ) ?? "null" ) as Partial<AddressDraft> | null;
        const rows = Array.isArray( stored?.rows ) ? stored.rows.filter( isDraftRow ) : [];

        return { rows, text: typeof stored?.text === "string" ? stored.text : "" };
    }
    catch
    {
        return { rows: [], text: "" };
    }
};
